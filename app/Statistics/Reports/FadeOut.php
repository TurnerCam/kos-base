<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class FadeOut extends Report
{
    public function name(): string
    {
        return 'Fade-out';
    }

    public function question(): string
    {
        return 'How long before leaving did members last visit?';
    }

    public function group(): string
    {
        return 'Staying';
    }

    public function about(): string
    {
        return 'For memberships that ended since 2018: the time between the last visit during the membership and the day it ended.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('fade-out', $period);

        return [Chart::bar(self::labels($rows, 'last_visit_before_leaving'))->axes('Time between last visit and leaving')
            ->series('Departures', self::numbers($rows, 'departures'))];
    }
}
