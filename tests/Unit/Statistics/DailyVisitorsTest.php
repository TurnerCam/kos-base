<?php

namespace Tests\Unit\Statistics;

use App\Models\Gatekeeper;
use App\Models\User;
use App\Statistics\Reports\DailyVisitors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Daily visitors, the dashboard's "Lab Activity (last 30 days)" chart, counts for each day of the
 * last month how many different members came in through any of the lab's doors.
 *
 * Any door is an entrance, found by type, never by id: gatekeeper ids differ between installs.
 * (Moved here from the old LabActivityChart when the dashboard moved to Chart.js 4.)
 */
final class DailyVisitorsTest extends TestCase
{
    use RefreshDatabase;

    private function swipe(User $user, Gatekeeper $gatekeeper, Carbon $at): void
    {
        DB::table('authentications')->insert([
            'user_id' => $user->id, 'gatekeeper_id' => $gatekeeper->id, 'rfid' => 'fob-'.$user->id,
            'result' => 'granted', 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /**
     * Two members come in yesterday: one through each of two doors, and the first comes in again
     * through the second door. A third member only uses a tool.
     *
     * Expects: 2 for yesterday and nothing on any other day: every door counts, each member once
     * a day, and tool use is not a visit.
     */
    public function test_it_counts_each_member_once_a_day_at_any_door_but_not_at_tools(): void
    {
        Carbon::setTestNow('2026-11-20 12:00:00');
        $mainDoor = Gatekeeper::factory()->create(['name' => 'Members Entrance', 'type' => 'doorway']);
        $sideDoor = Gatekeeper::factory()->create(['name' => 'Side Door', 'type' => 'doorway']);
        $tool = Gatekeeper::factory()->create(['name' => 'Table Saw', 'type' => 'lockout']);
        [$first, $second, $toolUser] = User::factory()->count(3)->active()->create()->all();

        $yesterday = Carbon::parse('2026-11-19 19:00:00');
        $this->swipe($first, $mainDoor, $yesterday);
        $this->swipe($first, $sideDoor, $yesterday->copy()->addHour());
        $this->swipe($second, $sideDoor, $yesterday);
        $this->swipe($toolUser, $tool, $yesterday);

        $values = (new DailyVisitors)->data()['values'];

        $this->assertSame(2, $values[count($values) - 2], 'yesterday');
        $this->assertSame(2, array_sum($values), 'no other day has visits');
        Carbon::setTestNow();
    }
}
