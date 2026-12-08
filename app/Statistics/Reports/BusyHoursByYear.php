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
        $rows = $this->rows('busy-hours-by-year', $period);
        $charts = [];
        foreach ([1, 2, 3] as $year) {
            $inYear = array_values(array_filter($rows, fn ($r) => (int) $r['year_number'] === $year));
            $charts[] = Chart::heatmap(self::DAYS, self::hours(), self::weekGrid($inYear, 'pct_of_year'), 'Share of the year (%)')
                ->title('Year starting '.$inYear[0]['year_starting']);
        }

        return $charts;
    }
}
