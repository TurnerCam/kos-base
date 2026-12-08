<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class BusyHours extends Report
{
    public function name(): string
    {
        return 'Busy hours';
    }

    public function question(): string
    {
        return 'Which days and hours is the lab busiest?';
    }

    public function group(): string
    {
        return 'Visits';
    }

    public function about(): string
    {
        return 'Key fobs at a door in each hour of a typical week, over the last three years of complete weeks. The doors record people coming in, not leaving, so this shows arrivals, not how many are inside.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('busy-hours', $period);

        return [Chart::heatmap(self::DAYS, self::hours(), self::weekGrid($rows, 'avg_fobs_at_door_per_week'), 'Key fobs in a typical week')];
    }
}
