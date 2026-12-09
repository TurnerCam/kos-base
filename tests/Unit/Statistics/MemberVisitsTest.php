<?php

namespace Tests\Unit\Statistics;

use App\Metrics\Builder;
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
 * lab's doors on one day. It shows 30 days, and a slider stretches it to 1,080 (about 3 years), 30
 * days at a time. Up to 90 days each point is a day, with Tuesdays (the open night) in green;
 * beyond that each point is a complete Monday-to-Sunday week's average visits per day. Today is
 * never shown: the chart ends yesterday.
 *
 * Doors are found by type, never by id: gatekeeper ids differ between installs. Swipe times are
 * stored in UTC (the door hardware sends them so); a visit counts on its Toronto day. The chart reads
 * the door_visits metric (App\Metrics), so each test works out the door metrics first.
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

    /** Works out the door metrics (the chart reads them), then the chart's data as of today. */
    private function data(): array
    {
        (new Builder)->run(new Period, null, ['door']);

        return (new MemberVisits)->data(new Period);
    }

    /** @return array<string, int|float> visits by day (or week) label, those with none left out */
    private function visitors(string $points = 'days'): array
    {
        $data = $this->data()[$points];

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

        $weeks = $this->data()['weeks'];

        $this->assertSame(['Week of Nov 9, 2026' => 0.6], $this->visitors('weeks'));
        $this->assertCount(155, $weeks['labels']);
        $this->assertSame('Week of Nov 9, 2026', end($weeks['labels']), 'the last complete week');
    }

    /**
     * One member comes in every day for the 52 weeks from Monday 17 November 2025 to Sunday
     * 15 November 2026.
     *
     * Expects: the 12-month average for the week of 9 November (the 52 weeks ending Sunday
     * 15 November) is 1.00 visit a day; for the week of 2 November it is 357 of 364 days, 0.98.
     * The line is drawn only past 52 weeks.
     */
    public function test_past_a_year_a_second_line_gives_the_12_month_rolling_average(): void
    {
        $member = User::factory()->active()->create();
        $rows = [];
        for ($day = Carbon::parse('2025-11-17 18:00:00', 'UTC'); $day->lte(Carbon::parse('2026-11-15 18:00:00', 'UTC')); $day->addDay()) {
            $rows[] = ['user_id' => $member->id, 'gatekeeper_id' => $this->mainDoor->id, 'rfid' => 'fob', 'result' => 'allow',
                'created_at' => $day->format('Y-m-d H:i:s'), 'updated_at' => $day->format('Y-m-d H:i:s')];
        }
        DB::table('authentications')->insert($rows);

        $weeks = $this->data()['weeks'];
        $this->assertSame([0.98, 1.0], array_slice($weeks['trend'], -2));
        $this->assertCount(155, $weeks['trend']);

        $line = (new MemberVisits)->charts(new Period)[0]->toArray()['window']['blocks']['series'][1];
        $this->assertSame(['12-month average', 52], [$line['label'], $line['onlyAbove']]);
    }

    /**
     * The weekly axis names each month once, on its first week, as a three-letter month; past a
     * year of weeks the chart uses the same labels with a two-digit year. Tooltips keep the full
     * "Week of" date.
     *
     * Expects: the week of 2 November (the first in November) is "Nov" / "Nov '26"; the week of
     * 9 November has no axis label.
     */
    public function test_the_weekly_axis_names_each_month_once(): void
    {
        $weeks = $this->data()['weeks'];
        $last = count($weeks['labels']) - 1;

        $this->assertSame(['Week of Nov 2, 2026', 'Nov', "Nov '26"], [$weeks['labels'][$last - 1], $weeks['axis'][$last - 1], $weeks['axisWithYear'][$last - 1]]);
        $this->assertSame(['', ''], [$weeks['axis'][$last], $weeks['axisWithYear'][$last]]);
        $this->assertCount(37, array_filter($weeks['axis']), 'one label per month, November 2023 to November 2026');
    }

    /**
     * Today (Friday 20 November) six members come in; yesterday only one did.
     *
     * Expects: the chart ends yesterday, showing its 1; today has no point at all, however many
     * members are in, so the chart can't show who is in the lab right now.
     */
    public function test_today_is_never_shown(): void
    {
        $members = User::factory()->count(7)->active()->create()->all();
        $this->swipe($members[6], $this->mainDoor, '2026-11-19 15:00:00');
        foreach (array_slice($members, 0, 6) as $member) {
            $this->swipe($member, $this->mainDoor, '2026-11-20 14:00:00');
        }

        $this->assertSame('Thu Nov 19', end($this->data()['days']['labels']));
        $this->assertSame(['Thu Nov 19' => 1], $this->visitors());
    }

    /**
     * Expects: 90 days of daily points ending yesterday, with every Tuesday (and only Tuesdays) in
     * green; a slider from 30 to 1,080 days in steps of 30, starting at 30; and 155 weekly points for
     * stops above 90 days, each 7 days.
     */
    public function test_the_chart_has_daily_points_to_90_days_and_weekly_points_beyond(): void
    {
        (new Builder)->run(new Period, null, ['door']);
        $chart = (new MemberVisits)->charts(new Period)[0]->toArray();

        $this->assertCount(90, $chart['labels']);
        $this->assertSame('Thu Nov 19', end($chart['labels']));
        $colours = $chart['series'][0]['pointColors'];
        $marked = array_keys(array_filter($colours));
        $this->assertCount(13, $marked, 'every Tuesday from Saturday 22 August to yesterday');
        foreach ($marked as $i) {
            $this->assertStringStartsWith('Tue ', $chart['labels'][$i]);
            $this->assertSame(MemberVisits::TUESDAY_COLOR, $colours[$i]);
        }

        $window = $chart['window'];
        $this->assertSame([30, 1080, 30, 30, 'days'], [$window['min'], $window['max'], $window['step'], $window['default'], $window['unit']]);
        $this->assertSame([90, 7, 'full weeks'], [$window['blocks']['above'], $window['blocks']['size'], $window['blocks']['unit']]);
        $this->assertCount(155, $window['blocks']['labels']);
        $this->assertCount(155, $window['blocks']['series'][0]['data']);
        $this->assertSame(['above' => 52, 'perYear' => 52], $window['blocks']['years'], 'past 52 weeks the slider counts years');
    }
}
