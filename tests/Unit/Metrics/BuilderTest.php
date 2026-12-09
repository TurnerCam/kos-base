<?php

namespace Tests\Unit\Metrics;

use App\Metrics\Builder;
use App\Metrics\Metrics;
use App\Models\Gatekeeper;
use App\Statistics\Period;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The metrics tables (App\Metrics): figures worked out ahead of time from the sensitive tables, so
 * the Statistics pages read small aggregate rows instead. "Wipe and recompute" replaces them all.
 *
 * Why: running every report straight on the door swipes and status history took seconds a page,
 * and every page read those tables. Now only the build reads them, and what it writes holds
 * counts only: no member ids, and nothing from today.
 *
 * These tests cover the door step, which runs on any database, and how snapshots are stored and
 * read back. The steps that run the reports' MySQL queries are tested in the Statistics suite.
 * Swipe times are UTC, as kOS stores them.
 */
final class BuilderTest extends TestCase
{
    use RefreshDatabase;

    private Period $period;

    private Gatekeeper $door;

    protected function setUp(): void
    {
        parent::setUp();
        // Today: Friday 20 November 2026 in Toronto.
        $this->period = new Period(CarbonImmutable::parse('2026-11-20 17:00:00', 'UTC'));
        $this->door = Gatekeeper::factory()->create(['name' => 'Members Entrance', 'type' => 'doorway']);
    }

    private function swipe(int $member, string $utc, ?Gatekeeper $gatekeeper = null, string $result = 'allow'): void
    {
        DB::table('authentications')->insert([
            'user_id' => $member, 'key_id' => $member, 'gatekeeper_id' => ($gatekeeper ?? $this->door)->id, 'rfid' => 'fob',
            'result' => $result, 'created_at' => $utc, 'updated_at' => $utc,
        ]);
    }

    private function day(string $name, string $from, string $to): array
    {
        return Metrics::series($name, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
    }

    /**
     * Member 1 comes in at 6:30 pm Toronto on Tuesday 17 November and again at 7:10 pm; member 2
     * at 9:30 pm, which is already Wednesday in UTC. Member 3 is refused, member 4 only uses a
     * tool, and member 5 comes in today.
     *
     * Expects: Tuesday has 2 visits and 2 key fobs, 1 of them in the evening; the hours are
     * counted in Toronto time; the days run up to yesterday, with 0 on Wednesday and Thursday;
     * nothing from today is stored.
     */
    public function test_door_metrics_count_each_member_once_a_day_in_toronto_time(): void
    {
        $tool = Gatekeeper::factory()->create(['name' => 'Table Saw', 'type' => 'lockout']);
        $this->swipe(1, '2026-11-17 23:30:00');
        $this->swipe(1, '2026-11-18 00:10:00');
        $this->swipe(2, '2026-11-18 02:30:00');
        $this->swipe(3, '2026-11-17 23:00:00', result: 'deny');
        $this->swipe(4, '2026-11-17 23:00:00', $tool);
        $this->swipe(5, '2026-11-20 14:00:00');

        (new Builder)->run($this->period, null, ['door']);

        $this->assertSame(['2026-11-17' => 2.0, '2026-11-18' => 0.0, '2026-11-19' => 0.0], $this->day('door_visits', '2026-11-01', '2026-11-21'));
        $this->assertSame(['2026-11-17' => 2.0, '2026-11-18' => 0.0, '2026-11-19' => 0.0], $this->day('door_fobs', '2026-11-01', '2026-11-21'));
        $this->assertSame(1.0, $this->day('door_evening_fobs', '2026-11-17', '2026-11-18')['2026-11-17']);
        $this->assertSame(['2026-11-17 18' => 1.0, '2026-11-17 19' => 1.0, '2026-11-17 21' => 1.0],
            $this->day('door_fobs_by_hour', '2026-11-01', '2026-11-21'));
        $this->assertSame(0, DB::table('metrics')->where('starts_at', '>=', '2026-11-20')->count(), 'nothing from today');
    }

    /**
     * Expects: no metric holds a member id: rows have a name, a period, a time or labels, and a
     * number, and nothing else.
     */
    public function test_metrics_have_no_member_ids(): void
    {
        $this->swipe(1, '2026-11-17 23:30:00');
        (new Builder)->run($this->period, null, ['door']);

        $this->assertSame(['id', 'name', 'period', 'starts_at', 'position', 'labels', 'value'], array_keys((array) DB::table('metrics')->first()));
    }

    /**
     * Expects: working the metrics out again replaces them (nothing doubled), and each build is
     * recorded with who ran it, the day its figures stop at, and its size.
     */
    public function test_wipe_and_recompute_replaces_everything_and_records_the_build(): void
    {
        $this->swipe(1, '2026-11-17 23:30:00');
        (new Builder)->run($this->period, null, ['door']);
        $rows = DB::table('metrics')->count();
        DB::table('metrics')->insert(['name' => 'stale', 'period' => 'day', 'starts_at' => '2026-01-01 00:00:00', 'value' => 1]);

        $build = (new Builder)->run($this->period, 42, ['door']);

        $this->assertSame($rows, DB::table('metrics')->count());
        $this->assertSame(0, DB::table('metrics')->where('name', 'stale')->count());
        $this->assertSame(2, DB::table('metric_builds')->count());
        $this->assertSame(['2026-11-20', $rows, 42], [(string) $build->as_of, (int) $build->rows, (int) $build->user_id]);
        $this->assertSame((int) $build->id, (int) Metrics::lastBuild()->id);
    }

    /**
     * A report's query returns rows with text columns (a quarter, a date) and number columns,
     * some of them empty.
     *
     * Expects: stored as snapshot metrics, the rows read back the same, in order: text as
     * labels, numbers as numbers, empty values still empty.
     */
    public function test_a_snapshot_reads_back_as_the_query_returned_it(): void
    {
        $queryRows = [
            ['quarter' => '2025 Q4', 'quarter_start' => '2025-10-01', 'admitted' => '12', 'members_after_6_months' => null, 'pct' => '41.5'],
            ['quarter' => '2026 Q1', 'quarter_start' => '2026-01-01', 'admitted' => '0', 'members_after_6_months' => '3', 'pct' => null],
        ];
        DB::table('metrics')->insert(Builder::snapshotRows('retention', $queryRows));

        $this->assertEquals([
            ['quarter' => '2025 Q4', 'quarter_start' => '2025-10-01', 'admitted' => 12, 'members_after_6_months' => null, 'pct' => 41.5],
            ['quarter' => '2026 Q1', 'quarter_start' => '2026-01-01', 'admitted' => 0, 'members_after_6_months' => 3, 'pct' => null],
        ], Metrics::snapshot('retention'));
        $this->assertSame([], Metrics::snapshot('retention-and-more'), 'only its own rows');
    }
}
