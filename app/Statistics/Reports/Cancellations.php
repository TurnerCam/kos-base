<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class Cancellations extends Report
{
    public function name(): string
    {
        return 'Cancellations';
    }

    public function question(): string
    {
        return 'Do members who cancel try a hiatus first?';
    }

    public function group(): string
    {
        return 'Staying';
    }

    public function about(): string
    {
        return 'A cancellation is a member becoming inactive or inactive-abandoned; terminations are left out. Split by whether they were on hiatus when they cancelled, had a hiatus in the year before, or neither.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('cancellations', $period);

        return [Chart::bar(self::labels($rows, 'year'))->stacked()
            ->series('No recent hiatus', self::numbers($rows, 'just_cancelled'))
            ->series('Hiatus in the past year', self::numbers($rows, 'cancelled_within_year_of_hiatus'))
            ->series('Cancelled from a hiatus', self::numbers($rows, 'cancelled_from_hiatus'))];
    }
}
