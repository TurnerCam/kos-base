<?php

namespace Tests\Unit\Statistics;

use App\Metrics\Builder;
use App\Models\Gatekeeper;
use App\Models\User;
use App\Statistics\Period;
use App\Statistics\Reports\BusyHours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Busy hours: two heat maps of key fobs at the doors by weekday and hour, each with a drop-down
 * of calendar years. A year is offered only when every weekday appears in it at least 16 times,
 * and each cell is that hour's total divided by how many of that weekday the year had. The top
 * map starts on the latest year and the bottom one on the year before. The report reads the
 * door_fobs_by_hour metric (App\Metrics), so each test works out the door metrics first.
 */
final class BusyHoursTest extends TestCase
{
    use RefreshDatabase;

    private Gatekeeper $door;

    protected function setUp(): void
    {
        parent::setUp();
        // Today is Friday 20 November 2026, noon in Toronto.
        Carbon::setTestNow(Carbon::parse('2026-11-20 17:00:00', 'UTC'));
        $this->door = Gatekeeper::factory()->create(['name' => 'Members Entrance', 'type' => 'doorway']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function swipe(User $user, string $utc): void
    {
        DB::table('authentications')->insert([
            'user_id' => $user->id, 'key_id' => $user->id, 'gatekeeper_id' => $this->door->id, 'rfid' => 'fob-'.$user->id,
            'result' => 'allow', 'created_at' => $utc, 'updated_at' => $utc,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function charts(): array
    {
        (new Builder)->run(new Period, null, ['door']);

        return array_map(fn ($chart) => $chart->toArray(), (new BusyHours)->charts(new Period));
    }

    /**
     * The first pass is on Monday 15 September 2025, so 2025 has only 15 or 16 of each weekday.
     * Every Monday in 2026 up to today (46 of them), one member comes in at 7 pm Toronto time,
     * and on the first Monday a second member comes in at the same hour.
     *
     * Expects: 2025 is not offered (it has only 15 Sundays); 2026 is, as "2026 so far", on both maps.
     * Monday 7 pm is 47 passes over 46 Mondays, 1.0 rounded; every other cell is 0. The colour
     * scale is shared.
     */
    public function test_only_years_with_16_of_each_weekday_are_offered(): void
    {
        $member = User::factory()->create();
        $this->swipe($member, '2025-09-15 23:00:00');
        for ($monday = Carbon::parse('2026-01-05 19:00:00', 'America/Toronto'); $monday->lt(Carbon::now()); $monday->addWeek()) {
            $this->swipe($member, $monday->copy()->utc()->format('Y-m-d H:i:s'));
        }
        $this->swipe(User::factory()->create(), '2026-01-06 00:00:00');

        [$top, $bottom] = $this->charts();

        $this->assertSame(['2026 so far'], array_column($top['choices']['options'], 'name'));
        $this->assertSame(['2026 so far', '2026 so far'], [$top['choices']['default'], $bottom['choices']['default']]);
        $this->assertSame(1.0, $top['values'][0][19]);
        $this->assertSame(1.0, $top['scaleMax']);
        $this->assertSame(0.0, array_sum(array_map('array_sum', array_slice($top['values'], 1))));
    }

    /**
     * Passes on every day from 1 January 2024 to today.
     *
     * Expects: 2024, 2025 and "2026 so far" are offered; the top map starts on 2026 and the bottom
     * one on 2025.
     */
    public function test_the_top_map_shows_this_year_and_the_bottom_one_last_year(): void
    {
        $member = User::factory()->create();
        for ($day = Carbon::parse('2024-01-01 12:00:00', 'UTC'); $day->lt(Carbon::now()->startOfDay()); $day->addDay()) {
            $this->swipe($member, $day->format('Y-m-d H:i:s'));
        }

        [$top, $bottom] = $this->charts();

        $this->assertSame(['2024', '2025', '2026 so far'], array_column($top['choices']['options'], 'name'));
        $this->assertSame(['2026 so far', '2025'], [$top['choices']['default'], $bottom['choices']['default']]);
    }
}
