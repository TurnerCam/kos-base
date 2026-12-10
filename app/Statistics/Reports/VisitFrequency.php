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
        return 'Today\'s members grouped by how often they visit, over the last 12 months (or since they joined). The first pie splits the members into those groups; the second splits all their visits the same way, so a small slice of members with a large slice of visits are the regulars.';
    }

    public function charts(Period $period): array
    {
        $all = $this->rows('visit-frequency');
        $rows = array_slice($all, 0, 5);
        $labels = self::labels($rows, 'how_often');
        $members = max(1, array_sum(self::numbers($rows, 'members')));
        $tenth = $all[5]['pct_of_all_visits'] ?? null;

        return [
            Chart::pie($labels)->percent()->half()->title('Share of members')
                ->series('Share of members', array_map(fn ($n) => round(100 * $n / $members, 1), self::numbers($rows, 'members'))),
            Chart::pie($labels)->percent()->half()
                ->title('Share of visits'.($tenth === null ? '' : "\nThe most frequent tenth of members made ".($tenth + 0).'% of them'))
                ->series('Share of visits', self::numbers($rows, 'pct_of_all_visits')),
        ];
    }
}
