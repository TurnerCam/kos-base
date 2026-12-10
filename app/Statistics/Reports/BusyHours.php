<?php

namespace App\Statistics\Reports;

use App\Metrics\Metrics;
use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;

final class BusyHours extends Report
{
    /** A year is offered only when every day of the week appears in it at least this many times. */
    public const MIN_WEEKS = 16;

    public function name(): string
    {
        return 'Busy hours';
    }

    public function question(): string
    {
        return 'Which days and hours is the lab busiest, and has that changed?';
    }

    public function group(): string
    {
        return 'Visits';
    }

    public function about(): string
    {
        return 'Key fobs at a door in each hour of the week, as an average over the year picked: each hour\'s total divided by how many of that weekday the year had. '
            .'Both maps share one colour scale, so years compare. The doors record people coming in, not leaving, so this shows arrivals, not how many are inside. '
            .'Only years with at least '.self::MIN_WEEKS.' of each weekday are offered; the current year runs to yesterday.';
    }

    public function charts(Period $period): array
    {
        $years = self::years($period);
        if ($years === []) {
            return [];
        }
        $names = array_keys($years);
        $top = end($names);
        $bottom = $names[count($names) - 2] ?? $top;

        return [
            Chart::heatmap(self::DAYS, self::hours(), $years[$top], 'average key fobs')->choices('Top year', $years, $top),
            Chart::heatmap(self::DAYS, self::hours(), $years[$bottom], 'average key fobs')->choices('Bottom year', $years, $bottom),
        ];
    }

    /**
     * Each calendar year with enough data, oldest first, named by year ("2026 so far" for the
     * current one), with its average key fobs in each hour of each weekday.
     *
     * @return array<string, list<list<float>>>
     */
    public static function years(Period $period): array
    {
        $first = Metrics::first('door_fobs_by_hour');
        if ($first === null) {
            return [];
        }
        $end = $period->today; // figures run to yesterday
        $years = [];
        for ($year = $first->year; $year <= $end->year; $year++) {
            $january = CarbonImmutable::create($year, 1, 1, 0, 0, 0, config('statistics.timezone'));
            $nextJanuary = $january->addYear();
            $from = $first->startOfDay()->greaterThan($january) ? $first->startOfDay() : $january;
            $to = $end->lessThan($nextJanuary) ? $end : $nextJanuary;
            $days = array_fill(0, 7, 0);
            for ($day = $from; $day < $to; $day = $day->addDay()) {
                $days[$day->dayOfWeekIso - 1]++;
            }
            if (min($days) < self::MIN_WEEKS) {
                continue;
            }
            $grid = self::doorHours($from, $to);
            $name = $to->lessThan($nextJanuary) ? $year.' so far' : (string) $year;
            $years[$name] = array_map(fn ($fobs, $weekday) => array_map(fn ($n) => round(10 * $n / $days[$weekday]) / 10, $fobs), $grid, array_keys($grid));
        }

        return $years;
    }
}
