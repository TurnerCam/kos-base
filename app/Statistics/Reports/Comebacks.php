<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class Comebacks extends Report
{
    public function name(): string
    {
        return 'Comebacks';
    }

    public function question(): string
    {
        return 'Of the people who left, how many came back, and after how long?';
    }

    public function group(): string
    {
        return 'Staying';
    }

    public function about(): string
    {
        return 'Every membership that has ended, by how long until the same person became a member again.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('comebacks', $period);

        return [Chart::bar(self::labels($rows, 'outcome'))->series('Departures', self::numbers($rows, 'departures'))];
    }
}
