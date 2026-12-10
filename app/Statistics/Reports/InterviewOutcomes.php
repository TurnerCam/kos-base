<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use App\Statistics\Table;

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
        return 'Membership';
    }

    public function about(): string
    {
        return 'Each bar is the people interviewed in one quarter; hover over it for the total. Joined: became active after the interview. Still an applicant: interviewed in the last 90 days and not yet joined. '
            .'Did not join: everyone else, including applicants left open past the 90 days they have to join. Complete quarters only.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('interview-outcomes');

        return [Chart::bar(self::labels($rows, 'quarter'))->stacked()->withTotal()
            ->series('Joined', self::numbers($rows, 'admitted'))
            ->series('Did not join', self::numbers($rows, 'did_not_join'))
            ->series('Still an applicant', self::numbers($rows, 'still_applicant'))];
    }

    public function tables(Period $period): array
    {
        $years = $this->rows('interview-years');
        if ($years === []) {
            return [];
        }
        $monthEnd = $period->monthEnd();
        $partYear = $monthEnd->month < 12 ? $monthEnd->year : null;
        $through = $monthEnd->format('F');

        $rows = [];
        foreach ($years as $i => $year) {
            $before = $years[$i - 1] ?? null;
            $part = $year['year'] === $partYear;
            // A part year is compared with the same months of the year before.
            $field = fn (string $column) => $part ? $column.'_to_month' : $column;
            $cells = [$part ? "{$year['year']} (January to {$through})" : (string) $year['year']];
            foreach (['interviews', 'joined', 'did_not_join'] as $column) {
                $cells[] = $year[$column];
                $cells[] = $before === null ? '' : self::change($year[$column], $before[$field($column)]);
            }
            $rows[] = $cells;
        }

        return [new Table('Each year', ['Year', 'Interviews', 'Change', 'Joined', 'Change', 'Did not join', 'Change'], $rows,
            'Change is compared with the year before'.($partYear ? ", and for {$partYear} with January to {$through} of ".($partYear - 1) : '')
            .'. Interviews include people still waiting to join (interviewed in the last 90 days), who are in neither Joined nor Did not join yet.')];
    }

    /** The change from $before to $now, as a count and a percentage: "+12 (+30%)". */
    private static function change(int $now, int $before): string
    {
        $difference = $now - $before;
        $sign = $difference > 0 ? '+' : ($difference < 0 ? '-' : '');
        $text = $sign.abs($difference);
        if ($before > 0 && $difference !== 0) {
            $text .= ' ('.$sign.abs((int) round(100 * $difference / $before)).'%)';
        }

        return $text;
    }
}
