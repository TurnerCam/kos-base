<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class LengthOfStay extends Report
{
    public function name(): string
    {
        return 'Length of stay';
    }

    public function question(): string
    {
        return 'How long did people who left stay, by the year they joined?';
    }

    public function group(): string
    {
        return 'Staying';
    }

    public function about(): string
    {
        return 'Each membership that has ended, by the year it began and how long it lasted, hiatus time included. Someone who left twice counts twice.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('length-of-stay', $period);

        return [Chart::bar(self::labels($rows, 'year_joined'))->stacked()->axes('Year joined')
            ->series('Left within a year', self::numbers($rows, 'left_within_1_year'))
            ->series('Left in years 2 and 3', self::numbers($rows, 'left_in_years_2_and_3'))
            ->series('Left after 3 years', self::numbers($rows, 'left_after_3_years'))];
    }
}
