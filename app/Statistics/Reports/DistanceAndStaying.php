<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class DistanceAndStaying extends Report
{
    public function name(): string
    {
        return 'Distance and staying';
    }

    public function question(): string
    {
        return 'Does distance from the lab go with how often members visit, or how long they stay?';
    }

    public function group(): string
    {
        return 'Staying';
    }

    public function about(): string
    {
        return 'Members grouped by straight-line distance from the lab (from the centre of their postal area). Visits: today\'s members, average visits a month over the last year. Staying: people who first joined since the move to Bedford Road, and the share still members a year later.';
    }

    public function credits(): ?string
    {
        return 'Postal area locations: GeoNames (geonames.org), licensed under CC BY 4.0.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('distance-and-staying', $period);
        $labels = self::labels($rows, 'distance_from_lab');

        return [
            Chart::bar($labels)->title('Average visits a month')->series('Visits a month', self::numbers($rows, 'average_visits_per_month')),
            Chart::bar($labels)->title('Still members a year after joining')->percent()->series('Still members', self::numbers($rows, 'pct_still_members')),
        ];
    }
}
