<?php

namespace Tests\Unit\Statistics;

use App\Models\Gatekeeper;
use App\Models\User;
use App\Statistics\Period;
use App\Statistics\Reports\DailyVisitors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Daily visitors, the dashboard's "Lab Activity" chart: how many different members came in
 * through any of the lab's doors on each day. It shows 30 days, and a slider stretches it to 360,
 * 30 days at a time. Tuesdays (the open night) are marked in green up to 90 days.
 *
 * Doors are found by type, never by id: gatekeeper ids differ between installs. Swipe times are
 * stored in UTC (the door hardware sends them so); a visit counts on its Toronto day.
 */
final class DailyVisitorsTest extends TestCase
{
    use RefreshDatabase;

    private Gatekeeper $mainDoor;

    private Gatekeeper $sideDoor;

    protected function setUp(): void
    {
        parent::setUp();
        // Today is Friday 20 November 2026, noon in Toronto.
        Carbon::setTestNow(Carbon::parse('2026-11-20 17:00:00', 'UTC'));
        $this->mainDoor = Gatekeeper::factory()->create(['name' => 'Members Entrance', 'type' => 'doorway']);
        $this->sideDoor = Gatekeeper::factory()->create(['name' => 'Side Door', 'type' => 'doorway']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function swipe(User $user, Gatekeeper $gatekeeper, string $utc, string $result = 'allow'): void
    {
        DB::table('authentications')->insert([
            'user_id' => $user->id, 'gatekeeper_id' => $gatekeeper->id, 'rfid' => 'fob-'.$user->id,
            'result' => $result, 'created_at' => $utc, 'updated_at' => $utc,
        ]);
    }

    /** @return array<string, int> visiting members by day label */
    private function byDay(int $days = 30): array
    {
        $data = (new DailyVisitors)->data($days);

        return array_filter(array_combine($data['labels'], $data['values']));
    }

    /**
     * Two members come in on Thursday 19 November: one through each door, and the first comes in
     * again through the other door. A third member only uses a tool, and a fourth is refused at
     * the door.
     *
     * Expects: 2 on Thursday and nothing on any other day: every door counts, each member once a
     * day, and neither tool use nor a refused swipe is a visit.
     */
    public function test_it_counts_each_member_once_a_day_at_any_door_but_not_tools_or_refusals(): void
    {
        $tool = Gatekeeper::factory()->create(['name' => 'Table Saw', 'type' => 'lockout']);
        [$first, $second, $toolUser, $refused] = User::factory()->count(4)->active()->create()->all();

        $this->swipe($first, $this->mainDoor, '2026-11-19 23:00:00');
        $this->swipe($first, $this->sideDoor, '2026-11-19 23:30:00');
        $this->swipe($second, $this->sideDoor, '2026-11-19 23:00:00');
        $this->swipe($toolUser, $tool, '2026-11-19 23:00:00');
        $this->swipe($refused, $this->mainDoor, '2026-11-19 23:00:00', 'deny');

        $this->assertSame(['Thu Nov 19' => 2], $this->byDay());
    }

    /**
     * A member comes in on Tuesday 17 November at 9:30 pm Toronto time, which is 2:30 am on
     * Wednesday in UTC.
     *
     * Expects: the visit counts on Tuesday, the open night, not Wednesday.
     */
    public function test_an_evening_visit_counts_on_its_toronto_day(): void
    {
        $this->swipe(User::factory()->active()->create(), $this->mainDoor, '2026-11-18 02:30:00');

        $this->assertSame(['Tue Nov 17' => 1], $this->byDay());
    }

    /**
     * Expects: the chart holds 360 days ending today, shows the last 30 first with a slider from
     * 30 to 360 in steps of 30, and marks every Tuesday (and only Tuesdays) in green, a colour
     * kept only up to 90 days.
     */
    public function test_the_chart_stretches_to_360_days_and_marks_tuesdays(): void
    {
        $chart = (new DailyVisitors)->charts(new Period)[0]->toArray();

        $this->assertCount(360, $chart['labels']);
        $this->assertSame('Fri Nov 20', end($chart['labels']));
        $this->assertSame(['min' => 30, 'max' => 360, 'step' => 30, 'default' => 30, 'unit' => 'days', 'coloursUpTo' => 90], $chart['window']);

        $colours = $chart['series'][0]['pointColors'];
        $marked = array_keys(array_filter($colours));
        $this->assertCount(51, $marked, 'every Tuesday in the 360 days from Wednesday 26 November 2025');
        foreach ($marked as $i) {
            $this->assertStringStartsWith('Tue ', $chart['labels'][$i]);
            $this->assertSame(DailyVisitors::TUESDAY_COLOR, $colours[$i]);
        }
    }
}
