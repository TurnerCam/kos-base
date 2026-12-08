<?php

namespace Tests\Unit\Statistics;

use App\Statistics\Period;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * The reports cover complete periods only, in the lab's time zone. These are the dates every
 * report query is given (see App\Statistics\Sql).
 */
final class PeriodTest extends TestCase
{
    /**
     * Today is Tuesday 8 December 2026, 2 am in Toronto (7 am UTC).
     *
     * Expects: the last complete month is November; the last complete week is 30 November to
     * 6 December; the last complete quarter is July to September; heat map periods end on the
     * Monday after the last complete week.
     */
    public function test_reports_run_to_the_last_complete_month_week_and_quarter(): void
    {
        $values = (new Period(CarbonImmutable::parse('2026-12-08 07:00:00', 'UTC')))->values();
        $date = fn (string $key) => $values[$key]->format('Y-m-d');

        $this->assertSame(['2026-11-30', '2026-11-01', '2026-12-01'], [$date('month_end'), $date('month_start'), $date('next_month')]);
        $this->assertSame('2026-11-30', $date('week_start'));
        $this->assertSame(['2026-07-01', '2026-10-01'], [$date('last_quarter'), $date('quarter_after')]);
        $this->assertSame(['2026-12-07', '2023-12-11'], [$date('heat_to'), $date('heat_from')]);
        $this->assertSame(['2025-12-01', '2025-11-30'], [$date('year_from'), $date('year_before')]);
    }

    /**
     * A time just after midnight UTC on the 1st is still the previous month in Toronto.
     *
     * Expects: on 1 December 2026 at 3 am UTC (10 pm on 30 November in Toronto), November is not
     * complete yet, so the last complete month is October.
     */
    public function test_the_month_turns_over_in_toronto_time_not_utc(): void
    {
        $period = new Period(CarbonImmutable::parse('2026-12-01 03:00:00', 'UTC'));

        $this->assertSame('2026-10-31', $period->monthEnd()->format('Y-m-d'));
    }

    /**
     * Expects: seasonal averages use the last six complete years, skipping 2020 and 2021 (the
     * COVID closure), and nothing before 2018.
     */
    public function test_season_years_skip_the_covid_closure(): void
    {
        $this->assertSame([2018, 2019, 2022, 2023, 2024, 2025], (new Period(CarbonImmutable::parse('2026-12-08')))->seasonYears());
        $this->assertSame([2018, 2019], (new Period(CarbonImmutable::parse('2022-03-01')))->seasonYears());
    }
}
