<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class EarlyVisits extends Report
{
    public function name(): string
    {
        return 'Early visits';
    }

    public function question(): string
    {
        return 'Do visits in the first 90 days predict who stays?';
    }

    public function group(): string
    {
        return 'Staying';
    }

    public function about(): string
    {
        return 'New members grouped by how many days they visited in their first 90 days, and the share still members a year after joining. Covers first-time members who joined at least a year ago.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('early-visits', $period);

        return [Chart::bar(self::labels($rows, 'visits_in_first_90_days'))->percent()->axes('Visits in the first 90 days', 'Still members after a year')
            ->series('Still members after a year', self::numbers($rows, 'pct_still_members'))];
    }
}
