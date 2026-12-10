<?php

namespace App\Statistics\Reports;

use App\Metrics\Metrics;
use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;

final class WeeklyVisits extends Report
{
    public function name(): string
    {
        return 'Weekly visits';
    }

    public function question(): string
    {
        return 'How many visits to the lab are there each week?';
    }

    public function group(): string
    {
        return 'Visits';
    }

    public function about(): string
    {
        return 'A visit is one key fob coming in through any door on one day: several passes on the same day are one visit. A key fob stands in for a person, so guests are not counted. Complete Monday-to-Sunday weeks only.';
    }

    public function charts(Period $period): array
    {
        $first = Metrics::first('door_fobs');
        $from = $first ? $first->startOfWeek(CarbonImmutable::MONDAY) : $period->weekStart();
        $days = Metrics::series('door_fobs', $from, $period->weekEnd()->addDay());

        $labels = $years = $visits = [];
        for ($monday = $from; $monday <= $period->weekStart(); $monday = $monday->addWeek()) {
            $labels[] = $monday->format('Y-m-d');
            // The axis shows only the year, on the first week of each; tooltips give the week.
            $years[] = $monday->year !== $monday->subWeek()->year ? (string) $monday->year : '';
            $visits[] = (int) array_sum(array_map(fn ($d) => $days[$monday->addDays($d)->format('Y-m-d')] ?? 0, range(0, 6)));
        }

        return [Chart::line($labels)->axisLabels($years)
            ->series('Each week', $visits, ['faint' => true])
            ->series('13-week average', self::movingAverage($visits))];
    }
}
