<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class Seasons extends Report
{
    public function name(): string
    {
        return 'Seasons';
    }

    public function question(): string
    {
        return 'Are there seasons to joining, leaving and visiting?';
    }

    public function group(): string
    {
        return 'Membership';
    }

    public function about(): string
    {
        return 'Averages for each month of the year over recent complete years, leaving out 2020 and 2021 (the COVID closure). The visits index compares each month with that year\'s monthly average (100 = average).';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('seasons', $period);
        $months = array_map(fn ($m) => substr($m, 0, 3), self::labels($rows, 'month'));

        return [
            Chart::line($months)->title('Visits compared with the yearly average (100)')->series('Visits index', self::numbers($rows, 'visits_index')),
            Chart::bar($months)->title('Joined and left, average per year')
                ->series('Joined', self::numbers($rows, 'joined_per_year'))
                ->series('Left', self::numbers($rows, 'left_per_year')),
        ];
    }
}
