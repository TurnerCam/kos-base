<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class InterviewOutcomes extends Report
{
    public function name(): string
    {
        return 'Interview outcomes';
    }

    public function question(): string
    {
        return 'What happened to the people interviewed in each quarter?';
    }

    public function group(): string
    {
        return 'Joining';
    }

    public function about(): string
    {
        return 'Joined: became active after the interview. Still an applicant: interviewed in the last 90 days and not yet joined. '
            .'Did not join: everyone else, including applicants left open past the 90 days they have to join. Complete quarters only.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('interview-outcomes', $period, ['apps_quarter' => Interviews::firstApplicationMonth($period)->startOfQuarter()]);

        return [Chart::bar(self::labels($rows, 'quarter'))->stacked()
            ->series('Joined', self::numbers($rows, 'admitted'))
            ->series('Did not join', self::numbers($rows, 'did_not_join'))
            ->series('Still an applicant', self::numbers($rows, 'still_applicant'))];
    }
}
