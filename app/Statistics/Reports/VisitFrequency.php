<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class VisitFrequency extends Report
{
    public function name(): string
    {
        return 'Visit frequency';
    }

    public function question(): string
    {
        return 'How often do members visit, and how concentrated is use of the lab?';
    }

    public function group(): string
    {
        return 'Visits';
    }

    public function about(): string
    {
        return 'Today\'s members by visits a month over the last 12 months (or since they joined), with each group\'s share of members and share of all visits.';
    }

    public function charts(Period $period): array
    {
        $rows = array_slice($this->rows('visit-frequency', $period), 0, 5);
        $members = max(1, array_sum(self::numbers($rows, 'members')));

        return [Chart::bar(self::labels($rows, 'how_often'))->percent()
            ->series('Share of members', array_map(fn ($n) => round(100 * $n / $members, 1), self::numbers($rows, 'members')))
            ->series('Share of visits', self::numbers($rows, 'pct_of_all_visits'))];
    }
}
