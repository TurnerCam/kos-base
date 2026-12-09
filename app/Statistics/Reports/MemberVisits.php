<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard's chart: member visits per day, where a visit is one member coming in on one day.
 * It shows each of the last 30 days and can be stretched to 1,080 (about 3 years), 30 days at a
 * time. Up to 90 days
 * it has a point per day, with Tuesdays (the open night) marked in green; beyond that, a point per
 * complete Monday-to-Sunday week giving the average visits per day that week, each slider stop
 * rounded up to whole weeks (1,080 days shows 155 weeks). Past 52 weeks the slider counts years of
 * 52 weeks (75 weeks: "Last 1.44 years"), and a second line appears: the 12-month rolling average,
 * the average visits per day over the 52 weeks ending each week. Every season is in each of its
 * windows exactly once, so the seasons cancel out and what is left is the lab growing or shrinking.
 *
 * Today is never shown: the chart ends yesterday, so it can't show who is in the lab right now.
 */
final class MemberVisits extends Report
{
    public const MOST_DAYS = 1080;

    public const STEP_DAYS = 30;

    /** Up to this many days, a point per day; beyond it, a point per week. */
    public const DAYS_UP_TO = 90;

    /** Enough whole weeks to cover MOST_DAYS. */
    public const WEEKS = 155;

    public const TUESDAY_COLOR = '#1baf7a';

    /** The trend line past a year: average visits per day over this many weeks. */
    public const TREND_WEEKS = 52;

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
            .'Past a year, a second line gives the 12-month rolling average: the average over the 52 weeks ending each week, '
            .'so seasons cancel out and it shows whether the lab is getting busier or quieter. '
            .'The chart ends yesterday; today is not shown.';
    }

    /**
     * Visits for each of the last DAYS_UP_TO days up to yesterday, and the average visits per day
     * in each of the last WEEKS complete weeks, oldest first.
     *
     * @return array{days: array{labels: list<string>, values: list<int>, tuesdays: list<bool>}, weeks: array{labels: list<string>, values: list<float>, trend: list<float>, axis: list<string>, axisWithYear: list<string>}}
     */
    public function data(): array
    {
        $timezone = config('statistics.timezone');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $yesterday = $today->subDay();
        $firstDay = $yesterday->subDays(self::DAYS_UP_TO - 1);
        $lastMonday = $today->startOfWeek(CarbonImmutable::MONDAY)->subWeek();
        $firstMonday = $lastMonday->subWeeks(self::WEEKS - 1);

        // Each day's visiting members, from the earlier of the two starts, keyed by member id.
        $visitors = [];
        // ...and a year further back, for the first week's 12-month average.
        $from = $firstDay->min($firstMonday->subWeeks(self::TREND_WEEKS - 1));
        for ($day = $from; $day <= $yesterday; $day = $day->addDay()) {
            $visitors[$day->format('Y-m-d')] = [];
        }

        // kOS stores swipe times in UTC; each is counted on its Toronto day. Toronto is always a
        // whole number of hours from UTC, so the day is worked out once per UTC hour, not per swipe.
        $dayOfHour = [];
        $swipes = DB::table('authentications')
            ->select('user_id', 'created_at')
            ->where('created_at', '>=', $from->setTimezone('UTC')->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $today->setTimezone('UTC')->format('Y-m-d H:i:s'))
            ->where('result', 'allow')
            ->where('user_id', '>', 0)
            ->whereIn('gatekeeper_id', DB::table('gatekeepers')->select('id')->where('type', 'doorway'))
            ->cursor();
        foreach ($swipes as $swipe) {
            $hour = substr((string) $swipe->created_at, 0, 13);
            $day = $dayOfHour[$hour] ??= CarbonImmutable::parse($hour.':00:00', 'UTC')->setTimezone($timezone)->format('Y-m-d');
            if (isset($visitors[$day])) {
                $visitors[$day][$swipe->user_id] = true;
            }
        }

        $days = ['labels' => [], 'values' => [], 'tuesdays' => []];
        for ($day = $firstDay; $day <= $yesterday; $day = $day->addDay()) {
            $days['labels'][] = $day->format('D M j');
            $days['values'][] = count($visitors[$day->format('Y-m-d')]);
            $days['tuesdays'][] = $day->isTuesday();
        }

        // Running totals of visits by day, so any run of days adds up with one subtraction:
        // visits from day a to day b = $total[b + 1] - $total[a].
        $total = [0];
        $index = [];
        foreach ($visitors as $day => $members) {
            $index[$day] = count($total) - 1;
            $total[] = end($total) + count($members);
        }
        $visits = fn (CarbonImmutable $last, int $days) => $total[$index[$last->format('Y-m-d')] + 1] - $total[$index[$last->subDays($days - 1)->format('Y-m-d')]];

        $weeks = ['labels' => [], 'values' => [], 'trend' => [], 'axis' => [], 'axisWithYear' => []];
        for ($monday = $firstMonday; $monday <= $lastMonday; $monday = $monday->addWeek()) {
            $sunday = $monday->addDays(6);
            $weeks['labels'][] = 'Week of '.$monday->format('M j, Y');
            $weeks['values'][] = round($visits($sunday, 7) / 7, 1);
            $weeks['trend'][] = round($visits($sunday, self::TREND_WEEKS * 7) / (self::TREND_WEEKS * 7), 2);
            // The axis names each month once, on its first week: "Dec", or "Dec '23" past a year.
            $newMonth = $monday->equalTo($firstMonday) || $monday->month !== $monday->subWeek()->month;
            $weeks['axis'][] = $newMonth ? $monday->format('M') : '';
            $weeks['axisWithYear'][] = $newMonth ? $monday->format("M 'y") : '';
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
                ['label' => '12-month average', 'data' => $data['weeks']['trend'], 'onlyAbove' => 52],
            ], ['plain' => $data['weeks']['axis'], 'withYear' => $data['weeks']['axisWithYear'], 'yearAbove' => 52])
            ->blocksInYearsAbove(52, 52)
            ->height(300)];
    }
}
