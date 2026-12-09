<?php

namespace App\Statistics;

use App\Metrics\Metrics;
use Carbon\CarbonImmutable;

/**
 * The dates the reports run up to. Reports cover complete periods only: up to the end of the
 * last complete month, or the last complete Monday-to-Sunday week, in the lab's time (Toronto).
 */
final class Period
{
    public readonly CarbonImmutable $today;

    public function __construct(?CarbonImmutable $now = null)
    {
        $this->today = ($now ?? CarbonImmutable::now())->setTimezone(config('statistics.timezone'))->startOfDay();
    }

    /**
     * The period the reports show: as of the day the metrics were last worked out (their figures
     * stop there), or today when they never have been.
     */
    public static function current(): self
    {
        $build = Metrics::lastBuild();

        return new self($build ? CarbonImmutable::parse($build->as_of.' 12:00:00', config('statistics.timezone')) : null);
    }

    /** The last day of the last complete month. */
    public function monthEnd(): CarbonImmutable
    {
        return $this->today->startOfMonth()->subDay();
    }

    /** The first day of the last complete month. */
    public function monthStart(): CarbonImmutable
    {
        return $this->monthEnd()->startOfMonth();
    }

    /** The Monday of the last complete week. */
    public function weekStart(): CarbonImmutable
    {
        return $this->today->startOfWeek(CarbonImmutable::MONDAY)->subWeek();
    }

    /** The Sunday that ends the last complete week. */
    public function weekEnd(): CarbonImmutable
    {
        return $this->weekStart()->addDays(6);
    }

    /**
     * The dates and numbers every report query can use (see Sql). Weeks are Monday to Sunday;
     * "heat" periods are whole weeks ending with the last complete week.
     *
     * @return array<string, CarbonImmutable|int|float|list<int>>
     */
    public function values(): array
    {
        $monthEnd = $this->monthEnd();
        $afterLastWeek = $this->weekEnd()->addDay();
        $quarterAfter = $monthEnd->addDay()->startOfQuarter();

        return [
            'month_end' => $monthEnd,
            'month_start' => $this->monthStart(),
            'next_month' => $monthEnd->addDay(),
            'month_number' => $monthEnd->month,
            'first_year' => $monthEnd->year - 3,
            'last_year' => $monthEnd->year,
            'year_from' => $monthEnd->subYear()->addDay(),
            'year_before' => $monthEnd->subYear(),
            'quarter_after' => $quarterAfter,
            'last_quarter' => $quarterAfter->subMonths(3),
            'week_start' => $this->weekStart(),
            'heat_weeks' => 156,
            'heat_from' => $afterLastWeek->subWeeks(156),
            'heat_to' => $afterLastWeek,
            'year1_from' => $afterLastWeek->subWeeks(156),
            'year2_from' => $afterLastWeek->subWeeks(104),
            'year3_from' => $afterLastWeek->subWeeks(52),
            'max_years' => $monthEnd->year - 2009,
            'season_years' => $this->seasonYears(),
            'season_year_count' => count($this->seasonYears()),
            'lab_latitude' => (float) config('statistics.lab.latitude'),
            'lab_longitude' => (float) config('statistics.lab.longitude'),
            'ring_km' => (int) config('statistics.ring_km'),
            'small_ring' => (int) config('statistics.small_ring'),
        ];
    }

    /**
     * Up to six recent complete years for seasonal averages, leaving out 2020 and 2021 (the
     * COVID closure), and nothing before 2018.
     *
     * @return list<int>
     */
    public function seasonYears(): array
    {
        $years = [];
        for ($year = $this->lastFullYear(); $year >= 2018 && count($years) < 6; $year--) {
            if ($year !== 2020 && $year !== 2021) {
                $years[] = $year;
            }
        }

        return array_reverse($years);
    }

    /** The last complete calendar year. */
    public function lastFullYear(): int
    {
        return $this->today->year - 1;
    }
}
