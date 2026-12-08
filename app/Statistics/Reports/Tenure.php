<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class Tenure extends Report
{
    public function name(): string
    {
        return 'Tenure';
    }

    public function question(): string
    {
        return 'How long have today\'s members been members?';
    }

    public function group(): string
    {
        return 'Membership';
    }

    public function about(): string
    {
        return 'Completed years since a member first joined. Someone who left and came back is counted from the first time they joined; time on hiatus counts.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('tenure', $period);

        return [Chart::bar(self::labels($rows, 'length_of_membership'))->axes('Completed years since first joining')
            ->series('Members', self::numbers($rows, 'members'))];
    }
}
