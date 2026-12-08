<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class Statuses extends Report
{
    public function name(): string
    {
        return 'Statuses';
    }

    public function question(): string
    {
        return 'How many people are in each membership status?';
    }

    public function group(): string
    {
        return 'Membership';
    }

    public function about(): string
    {
        return 'Every member record by its status at the end of the last complete month. An applicant still waiting more than 90 days '
            .'after their interview is counted as applicant-abandoned.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('statuses', $period);

        return [Chart::bar(self::labels($rows, 'status'))->series('People', self::numbers($rows, 'people'))];
    }
}
