<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard's chart: member visits per day, where a visit is one member coming in on one day.
 * It shows each of the last 30 days and can be stretched to 360, 30 days at a time. Up to 90 days
 * it has a point per day, with Tuesdays (the open night) marked in green; beyond that, a point per
 * complete Monday-to-Sunday week giving the average visits per day that week, each slider stop
 * rounded up to whole weeks (360 days shows 52 weeks).
 *
 * Today's count is left off until at least TODAY_AT_LEAST members have come in, so the chart can't
 * show who is in the lab right now. Past days show whatever they had.
 */
final class MemberVisits extends Report
{
    public const MOST_DAYS = 360;

    public const STEP_DAYS = 30;

    /** Up to this many days, a point per day; beyond it, a point per week. */
    public const DAYS_UP_TO = 90;

    public const WEEKS = 52;

    public const TUESDAY_COLOR = '#1baf7a';

    /** Today's count is shown only once at least this many members have come in. */
    public const TODAY_AT_LEAST = 5;

    public function name(): string
    {
        return 'Member visits per day';
    }

    public function question(): string
    {
        return 'How many members came to the lab each day?';
    }

    public function group(): string
    {
        return 'Visits';
    }

    public function about(): string
    {
        return 'Each member counts once a day, however many times or through however many doors they came in. '
            .'Every door counts (doors are found by type); refused swipes and tool use do not. Days are Toronto days. '
            .'Up to '.self::DAYS_UP_TO.' days, each point is a day and green dots are Tuesdays, the open night. '
            .'Beyond that, each point is a complete Monday-to-Sunday week: its visits divided by 7, '
            .'so a member who came every day of the week counts 7 times. '
            .'Today is shown only once at least '.self::TODAY_AT_LEAST.' members have come in.';
    }

    /**
     * Visits for each of the last DAYS_UP_TO days (today only once it has TODAY_AT_LEAST), and the
     * average visits per day in each of the last WEEKS complete weeks, oldest first.
     *
     * @return array{days: array{labels: list<string>, values: list<int>, tuesdays: list<bool>}, weeks: array{labels: list<string>, values: list<float>}}
     */
    public function data(): array
    {
        $timezone = config('statistics.timezone');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $firstDay = $today->subDays(self::DAYS_UP_TO - 1);
        $lastMonday = $today->startOfWeek(CarbonImmutable::MONDAY)->subWeek();
        $firstMonday = $lastMonday->subWeeks(self::WEEKS - 1);

        // Each day's visiting members, from the earlier of the two starts, keyed by member id.
        $visitors = [];
        $from = $firstDay->min($firstMonday);
        for ($day = $from; $day <= $today; $day = $day->addDay()) {
            $visitors[$day->format('Y-m-d')] = [];
        }

        // kOS stores swipe times in UTC; each is counted on its Toronto day.
        DB::table('authentications')
            ->where('created_at', '>=', $from->setTimezone('UTC')->format('Y-m-d H:i:s'))
            ->where('result', 'allow')
            ->where('user_id', '>', 0)
            ->whereIn('gatekeeper_id', DB::table('gatekeepers')->select('id')->where('type', 'doorway'))
            ->orderBy('id')
            ->each(function ($swipe) use (&$visitors, $timezone) {
                $day = CarbonImmutable::parse($swipe->created_at, 'UTC')->setTimezone($timezone)->format('Y-m-d');
                if (isset($visitors[$day])) {
                    $visitors[$day][$swipe->user_id] = true;
                }
            }, 2000);

        $days = ['labels' => [], 'values' => [], 'tuesdays' => []];
        for ($day = $firstDay; $day <= $today; $day = $day->addDay()) {
            $visits = count($visitors[$day->format('Y-m-d')]);
            if ($day->equalTo($today) && $visits < self::TODAY_AT_LEAST) {
                break;
            }
            $days['labels'][] = $day->format('D M j');
            $days['values'][] = $visits;
            $days['tuesdays'][] = $day->isTuesday();
        }

        $weeks = ['labels' => [], 'values' => []];
        for ($monday = $firstMonday; $monday <= $lastMonday; $monday = $monday->addWeek()) {
            $visits = 0;
            for ($i = 0; $i < 7; $i++) {
                $visits += count($visitors[$monday->addDays($i)->format('Y-m-d')]);
            }
            $weeks['labels'][] = 'Week of '.$monday->format('M j, Y');
            $weeks['values'][] = round($visits / 7, 1);
        }

        return ['days' => $days, 'weeks' => $weeks];
    }

    public function charts(Period $period): array
    {
        $data = $this->data();

        return [Chart::line($data['days']['labels'])
            ->series('Member visits', $data['days']['values'], [
                'fill' => true,
                'pointColors' => array_map(fn ($tuesday) => $tuesday ? self::TUESDAY_COLOR : null, $data['days']['tuesdays']),
            ])
            ->window(self::STEP_DAYS, self::MOST_DAYS, self::STEP_DAYS, self::STEP_DAYS, 'days')
            ->inBlocksAbove(self::DAYS_UP_TO, 7, 'full weeks', $data['weeks']['labels'], [
                ['label' => 'Average visits per day', 'data' => $data['weeks']['values'], 'fill' => true],
            ])
            ->height(300)];
    }
}
