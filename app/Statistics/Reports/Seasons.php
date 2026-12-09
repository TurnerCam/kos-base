<?php

namespace App\Statistics\Reports;

use App\Metrics\Metrics;
use App\Statistics\Chart;
use App\Statistics\Period;
use App\Statistics\Report;
use Carbon\CarbonImmutable;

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
        $seasonYears = $period->seasonYears();
        $months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        $from = CarbonImmutable::create(min($seasonYears ?: [2018]), 1, 1, 0, 0, 0, config('statistics.timezone'));
        $to = $from->setYear(max($seasonYears ?: [2018]) + 1);

        // Visits, joining and leaving by year and month, in the season years.
        $byMonth = function (string $name) use ($from, $to, $seasonYears): array {
            $out = [];
            foreach (Metrics::series($name, $from, $to) as $start => $n) {
                [$year, $month] = [(int) substr($start, 0, 4), (int) substr($start, 5, 2)];
                if ($n > 0 && in_array($year, $seasonYears, true)) {
                    $out[$year][$month] = ($out[$year][$month] ?? 0) + (int) $n;
                }
            }

            return $out;
        };
        $visits = $byMonth('door_visits');
        $joined = $byMonth('members_joined');
        $left = $byMonth('members_left');

        // Each month's visits as a share of its year's monthly average (100), averaged over the years.
        $index = [];
        foreach ($visits as $counts) {
            $average = array_sum($counts) / count($counts);
            foreach ($counts as $month => $n) {
                $index[$month][] = 100 * $n / $average;
            }
        }

        $perYear = fn (array $byYear, int $month) => round(array_sum(array_map(fn ($y) => $y[$month] ?? 0, $byYear)) / max(1, count($seasonYears)), 1);
        $labels = array_map(fn ($m) => substr($m, 0, 3), $months);

        return [
            Chart::line($labels)->title('Visits compared with the yearly average (100)')
                ->series('Visits index', array_map(fn ($m) => isset($index[$m]) ? round(array_sum($index[$m]) / count($index[$m])) : null, range(1, 12))),
            Chart::bar($labels)->title('Joined and left, average per year')
                ->series('Joined', array_map(fn ($m) => $perYear($joined, $m), range(1, 12)))
                ->series('Left', array_map(fn ($m) => $perYear($left, $m), range(1, 12))),
        ];
    }
}
