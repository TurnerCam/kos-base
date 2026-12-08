<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class Hiatuses extends Report
{
    public function name(): string
    {
        return 'Hiatuses';
    }

    public function question(): string
    {
        return 'How do hiatuses end, by the year they started?';
    }

    public function group(): string
    {
        return 'Staying';
    }

    public function about(): string
    {
        return 'A hiatus runs from going on hiatus to the next status that is not hiatus or suspended; an extension is part of the same hiatus. Returned: active again. Left: left without returning. Still away: no end yet.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('hiatuses', $period);

        return [Chart::bar(self::labels($rows, 'year'))->stacked()
            ->series('Returned', self::numbers($rows, 'returned'))
            ->series('Left without returning', self::numbers($rows, 'left_without_returning'))
            ->series('Still on hiatus', self::numbers($rows, 'still_on_hiatus'))];
    }
}
