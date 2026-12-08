<?php

namespace App\Statistics\Reports;

use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;

final class EveningArrivals extends Report
{
    public function name(): string
    {
        return 'Evening arrivals';
    }

    public function question(): string
    {
        return 'Is evening attendance up since the skill-group nights began?';
    }

    public function group(): string
    {
        return 'Visits';
    }

    public function about(): string
    {
        return 'Key fobs coming in between 6 and 8 pm on each weekday, as an average per week, for the same months of each of the last four years.';
    }

    public function charts(Period $period): array
    {
        $rows = $this->rows('evening-arrivals', $period);
        $chart = Chart::bar(self::DAYS)->axes(null, 'Arrivals per week');
        foreach (array_values(array_unique(array_column($rows, 'year'))) as $year) {
            $byDay = array_column(array_filter($rows, fn ($r) => $r['year'] == $year), 'evening_arrivals_per_week', 'day_number');
            $chart->series((string) $year, array_map(fn ($d) => (float) ($byDay[$d] ?? 0), range(1, 7)));
        }

        return [$chart];
    }
}
