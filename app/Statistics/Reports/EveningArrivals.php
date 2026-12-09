<?php

namespace App\Statistics\Reports;

use App\Metrics\Metrics;
use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;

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
        $values = $period->values();
        $from = CarbonImmutable::create($values['first_year'], 1, 1, 0, 0, 0, config('statistics.timezone'));
        $fobs = Metrics::series('door_fobs', $from, $values['next_month']);
        $evening = Metrics::series('door_evening_fobs', $from, $values['next_month']);

        // For each year and weekday: the evening key fobs, and the days with any door use.
        $years = [];
        foreach ($fobs as $day => $count) {
            if ($count > 0 && (int) substr($day, 5, 2) <= $values['month_number']) {
                $weekday = CarbonImmutable::parse($day)->dayOfWeekIso;
                $years[substr($day, 0, 4)][$weekday][] = $evening[$day] ?? 0;
            }
        }
        ksort($years);

        $chart = Chart::bar(self::DAYS)->axes(null, 'Arrivals per week');
        foreach ($years as $year => $byDay) {
            $chart->series((string) $year, array_map(
                fn ($d) => isset($byDay[$d]) ? round(array_sum($byDay[$d]) / count($byDay[$d]), 1) : 0.0, range(1, 7)));
        }

        return [$chart];
    }
}
