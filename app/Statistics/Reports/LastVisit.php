<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class LastVisit extends Report
{
    public function name(): string
    {
        return 'Last visit';
    }

    public function question(): string
    {
        return 'When did today\'s active members last visit?';
    }

    public function group(): string
    {
        return 'Visits';
    }

    public function about(): string
    {
        return 'Active members by the month of their last visit through any door, going back two years. Members with no visit recorded are left out.';
    }

    public function charts(Period $period): array
    {
        $rows = array_values(array_filter($this->rows('last-visit', $period), fn ($r) => $r['months_ago'] !== null));
        $labels = self::labels($rows, 'month_of_last_visit');
        $labels[count($labels) - 1] .= ' or earlier';

        return [Chart::bar($labels)->axes('Month of last visit')->series('Active members', self::numbers($rows, 'active'))];
    }
}
