<?php

namespace Tests\Unit\Statistics;

use App\Models\Gatekeeper;
use App\Models\User;
use App\Statistics\Period;
use App\Statistics\Reports\MemberVisits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Member visits per day, the dashboard's chart: a visit is one member coming in through any of the
 * lab's doors on one day. It shows 30 days, and a slider stretches it to 360, 30 days at a time. Up
 * to 90 days each point is a day, with Tuesdays (the open night) in green; beyond that each point
 * is a complete Monday-to-Sunday week's average visits per day. Today is left off until at least
 * 5 members have come in.
 *
 * Doors are found by type, never by id: gatekeeper ids differ between installs. Swipe times are
 * stored in UTC (the door hardware sends them so); a visit counts on its Toronto day.
 */
final class MemberVisitsTest extends TestCase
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

    /** @return array<string, int|float> visits by day (or week) label, those with none left out */
    private function visitors(string $points = 'days'): array
    {
        $data = (new MemberVisits)->data()[$points];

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

        $this->assertSame(['Thu Nov 19' => 2], $this->visitors());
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

        $this->assertSame(['Tue Nov 17' => 1], $this->visitors());
    }

    /**
     * In the week of 9 November: one member comes in on Tuesday, Thursday and Saturday, and
     * twice on Thursday through the other door; another comes in on Thursday. One more comes in on
     * Tuesday of this week, which is not over yet.
     *
     * Expects: the week of 9 November averages 4 visits / 7 days = 0.6 visits per day (the first
     * member counts once on each day they came, three times in all), and the unfinished week has
     * no point: weeks are complete, Monday to Sunday.
     */
    public function test_beyond_90_days_each_point_is_a_complete_weeks_average_visits_per_day(): void
    {
        [$regular, $other, $thisWeek] = User::factory()->count(3)->active()->create()->all();
        $this->swipe($regular, $this->mainDoor, '2026-11-10 23:00:00');
        $this->swipe($regular, $this->mainDoor, '2026-11-12 23:00:00');
        $this->swipe($regular, $this->sideDoor, '2026-11-12 23:30:00');
        $this->swipe($regular, $this->mainDoor, '2026-11-14 18:00:00');
        $this->swipe($other, $this->sideDoor, '2026-11-12 23:00:00');
        $this->swipe($thisWeek, $this->sideDoor, '2026-11-17 23:00:00');

        $weeks = (new MemberVisits)->data()['weeks'];

        $this->assertSame(['Week of Nov 9, 2026' => 0.6], $this->visitors('weeks'));
        $this->assertCount(52, $weeks['labels']);
        $this->assertSame('Week of Nov 9, 2026', end($weeks['labels']), 'the last complete week');
    }

    /**
     * Today (Friday 20 November): four members come in, then a fifth. Yesterday only one member
     * came in.
     *
     * Expects: with four, today has no point at all (so nobody can tell who is in the lab now) but
     * yesterday's 1 is shown; with the fifth, today shows 5.
     */
    public function test_today_is_shown_only_once_five_members_have_come_in(): void
    {
        $members = User::factory()->count(6)->active()->create()->all();
        $this->swipe($members[5], $this->mainDoor, '2026-11-19 15:00:00');
        foreach (array_slice($members, 0, 4) as $member) {
            $this->swipe($member, $this->mainDoor, '2026-11-20 14:00:00');
        }

        $days = (new MemberVisits)->data()['days'];
        $this->assertSame('Thu Nov 19', end($days['labels']));
        $this->assertSame(['Thu Nov 19' => 1], $this->visitors());

        $this->swipe($members[4], $this->mainDoor, '2026-11-20 16:00:00');
        $this->assertSame(['Thu Nov 19' => 1, 'Fri Nov 20' => 5], $this->visitors());
    }

    /**
     * With nobody in yet today:
     *
     * Expects: 89 days of daily points ending yesterday, with every Tuesday (and only Tuesdays) in
     * green; a slider from 30 to 360 days in steps of 30, starting at 30; and 52 weekly points for
     * stops above 90 days, each 7 days.
     */
    public function test_the_chart_has_daily_points_to_90_days_and_weekly_points_beyond(): void
    {
        $chart = (new MemberVisits)->charts(new Period)[0]->toArray();

        $this->assertCount(89, $chart['labels']);
        $this->assertSame('Thu Nov 19', end($chart['labels']));
        $colours = $chart['series'][0]['pointColors'];
        $marked = array_keys(array_filter($colours));
        $this->assertCount(13, $marked, 'every Tuesday from Sunday 23 August to yesterday');
        foreach ($marked as $i) {
            $this->assertStringStartsWith('Tue ', $chart['labels'][$i]);
            $this->assertSame(MemberVisits::TUESDAY_COLOR, $colours[$i]);
        }

        $window = $chart['window'];
        $this->assertSame([30, 360, 30, 30, 'days'], [$window['min'], $window['max'], $window['step'], $window['default'], $window['unit']]);
        $this->assertSame([90, 7, 'full weeks'], [$window['blocks']['above'], $window['blocks']['size'], $window['blocks']['unit']]);
        $this->assertCount(52, $window['blocks']['labels']);
        $this->assertCount(52, $window['blocks']['series'][0]['data']);
    }
}
