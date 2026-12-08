<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class Retention extends Report
{
    private const HORIZONS = ['6' => '6 months', '12' => '1 year', '24' => '2 years', '36' => '3 years'];

    public function name(): string
    {
        return 'Retention';
    }

    public function question(): string
    {
        return 'Of the people who joined after an interview, what share were still members later?';
    }

    public function group(): string
    {
        return 'Staying';
    }

    public function about(): string
    {
        return 'Grouped by the year of the interview. A line stops where not everyone interviewed that year has been a member that long yet. '
            .'Member means active or on hiatus; someone who left and came back counts at any date they were back.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('retention', $period, ['apps_quarter' => Interviews::firstApplicationMonth($period)->startOfQuarter()]);
        $years = array_values(array_unique(array_map(fn ($r) => substr($r['quarter'], 0, 4), $rows)));

        $chart = Chart::line($years)->percent()->axes('Year of interview', 'Still members');
        foreach (self::HORIZONS as $months => $label) {
            $column = "members_after_{$months}_months";
            $chart->series("After {$label}", array_map(function ($year) use ($rows, $column) {
                $inYear = array_filter($rows, fn ($r) => str_starts_with($r['quarter'], $year) && (int) $r['admitted'] > 0);
                if (! $inYear || array_filter($inYear, fn ($r) => $r[$column] === null)) {
                    return null;
                }

                return round(100 * array_sum(array_column($inYear, $column)) / array_sum(array_column($inYear, 'admitted')), 1);
            }, $years));
        }

        return [$chart];
    }
}
