<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard's chart: different members coming in each day. It shows the last 30 days and
 * can be stretched to 360, 30 days at a time. Tuesdays, the open night, are marked in green
 * when 90 days or fewer are shown.
 */
final class DailyVisitors extends Report
{
    public const MOST_DAYS = 360;

    public const STEP_DAYS = 30;

    public const TUESDAYS_UP_TO = 90;

    public const TUESDAY_COLOR = '#1baf7a';

    public function name(): string
    {
        return 'Daily visitors';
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
            .'Green dots are Tuesdays, the open night, shown when the chart covers '.self::TUESDAYS_UP_TO.' days or fewer.';
    }

    /**
     * Visiting members for each of the last $days days, today included, oldest first.
     *
     * @return array{labels: list<string>, values: list<int>, tuesdays: list<bool>}
     */
    public function data(int $days = self::MOST_DAYS): array
    {
        $timezone = config('statistics.timezone');
        $first = CarbonImmutable::now($timezone)->startOfDay()->subDays($days - 1);

        $members = [];
        for ($day = $first, $i = 0; $i < $days; $day = $day->addDay(), $i++) {
            $members[$day->format('Y-m-d')] = [];
        }

        // kOS stores swipe times in UTC; each is counted on its Toronto day.
        DB::table('authentications')
            ->where('created_at', '>=', $first->setTimezone('UTC')->format('Y-m-d H:i:s'))
            ->where('result', 'allow')
            ->where('user_id', '>', 0)
            ->whereIn('gatekeeper_id', DB::table('gatekeepers')->select('id')->where('type', 'doorway'))
            ->orderBy('id')
            ->each(function ($swipe) use (&$members, $timezone) {
                $day = CarbonImmutable::parse($swipe->created_at, 'UTC')->setTimezone($timezone)->format('Y-m-d');
                if (isset($members[$day])) {
                    $members[$day][$swipe->user_id] = true;
                }
            }, 2000);

        $dates = array_map(fn ($day) => CarbonImmutable::parse($day, $timezone), array_keys($members));

        return [
            'labels' => array_map(fn ($date) => $date->format('D M j'), $dates),
            'values' => array_map('count', array_values($members)),
            'tuesdays' => array_map(fn ($date) => $date->isTuesday(), $dates),
        ];
    }

    public function charts(Period $period): array
    {
        $data = $this->data();

        return [Chart::line($data['labels'])
            ->series('Visiting members', $data['values'], [
                'fill' => true,
                'pointColors' => array_map(fn ($tuesday) => $tuesday ? self::TUESDAY_COLOR : null, $data['tuesdays']),
            ])
            ->window(self::STEP_DAYS, self::MOST_DAYS, self::STEP_DAYS, self::STEP_DAYS, 'days', self::TUESDAYS_UP_TO)
            ->height(300)];
    }
}
