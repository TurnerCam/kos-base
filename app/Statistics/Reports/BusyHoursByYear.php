<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class BusyHoursByYear extends Report
{
    public function name(): string
    {
        return 'Busy hours by year';
    }

    public function question(): string
    {
        return 'Has the busy period shifted over the last three years?';
    }

    public function group(): string
    {
        return 'Visits';
    }

    public function about(): string
    {
        return 'Busy hours for each of the last three years (52 complete weeks each), as each hour\'s share of that year\'s door use, so the years compare even as membership changes.';
    }

    public function charts(Period $period): array
    {
        $values = $period->values();
        $charts = [];
        foreach (['year1_from', 'year2_from', 'year3_from'] as $start) {
            $from = $values[$start];
            $grid = self::doorHours($from, $from->addDays(364));
            // Shares in hundredths of a percent, rounded half up (0.065 is 0.07).
            $total = array_sum(array_map('array_sum', $grid));
            $shares = array_map(fn ($day) => array_map(fn ($fobs) => $total > 0 ? round(10000 * $fobs / $total) / 100 : 0.0, $day), $grid);
            $charts[] = Chart::heatmap(self::DAYS, self::hours(), $shares, 'Share of the year (%)')
                ->title('Year starting '.$from->format('Y-m-d'));
        }

        return $charts;
    }
}
