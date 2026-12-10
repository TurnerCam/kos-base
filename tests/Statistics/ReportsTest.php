<?php

namespace Tests\Statistics;

use App\Metrics\Builder;
use App\Metrics\Metrics;
use App\Models\Gatekeeper;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserRole;
use App\Statistics\Catalogue;
use App\Statistics\Period;
use App\Statistics\Reports\Distance;
use App\Statistics\Reports\InterviewOutcomes;
use App\Statistics\Reports\Statuses;
use App\Statistics\Reports\WeeklyVisits;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Every Statistics report against a small, known history, read from the metrics tables after they
 * are worked out (App\Metrics\Builder) as of the test's today. The report queries are MySQL only
 * (window functions, CONVERT_TZ with the America/Toronto zone), so this suite runs against a
 * throwaway MySQL database with time zone tables; see tests/Statistics/README.md.
 *
 * Times below are UTC, as kOS stores them.
 */
final class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private Period $period;

    private Gatekeeper $door;

    private Gatekeeper $sideDoor;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('The Statistics reports run on MySQL only; see tests/Statistics/README.md.');
        }

        // Today: Tuesday 8 December 2026. Last complete month: November; last complete week: 30 Nov to 6 Dec.
        $this->period = new Period(CarbonImmutable::parse('2026-12-08 15:00:00', 'UTC'));
        $this->door = Gatekeeper::factory()->create(['name' => 'Members Entrance', 'type' => 'doorway']);
        $this->sideDoor = Gatekeeper::factory()->create(['name' => 'Dumpster Door', 'type' => 'doorway']);
        Gatekeeper::factory()->create(['name' => 'Laser Cutter', 'type' => 'lockout']);
    }

    /** A member with a status history: [UTC time, status] pairs, and their key fob. */
    private function member(array $history, string $postal = 'N2H 1A1'): User
    {
        $user = User::factory()->create(['status' => end($history)[1], 'postal' => $postal]);
        foreach ($history as [$at, $status]) {
            DB::table('user_statuses')->insert(['user_id' => $user->id, 'status' => $status, 'updated_by' => 0, 'created_at' => $at, 'updated_at' => $at]);
        }
        DB::table('form_submissions')->insert([
            'form_id' => 1, 'form_name' => 'Membership Application', 'special_form' => 'new_user_app', 'submitted_by' => $user->id,
            'user_id' => $user->id, 'submitter_ip' => '192.0.2.1', 'submitter_agent' => 'test', 'data' => '{}',
            'created_at' => $history[0][0], 'updated_at' => $history[0][0],
        ]);

        return $user;
    }

    /** Works out every metric as of the test's today; the reports read only those. */
    private function build(): void
    {
        (new Builder)->run($this->period);
    }

    private function swipe(User $user, Gatekeeper $gatekeeper, string $at): void
    {
        DB::table('authentications')->insert([
            'gatekeeper_id' => $gatekeeper->id, 'rfid' => 'fob', 'result' => 'allow', 'key_id' => $user->id,
            'user_id' => $user->id, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function history(): array
    {
        $steady = $this->member([['2024-01-10 18:00:00', 'applicant'], ['2024-02-01 18:00:00', 'active']]);
        $suspended = $this->member([['2025-03-10 18:00:00', 'applicant'], ['2025-04-01 18:00:00', 'active'], ['2026-06-01 18:00:00', 'suspended']]);
        $this->member([['2023-05-10 18:00:00', 'applicant'], ['2023-06-01 18:00:00', 'active'], ['2025-01-15 18:00:00', 'hiatus'], ['2025-07-15 18:00:00', 'inactive']]);

        // Week of 30 Nov 2026: $steady comes on Monday (twice, through both doors) and Wednesday.
        // Wednesday 9:30 pm Toronto is already Thursday in UTC, but is still a Wednesday visit.
        $this->swipe($steady, $this->door, '2026-11-30 23:00:00');
        $this->swipe($steady, $this->sideDoor, '2026-12-01 00:30:00');
        $this->swipe($steady, $this->door, '2026-12-03 02:30:00');
        $this->swipe($suspended, $this->door, '2026-11-10 22:00:00');
        $this->build();

        return compact('steady', 'suspended');
    }

    /**
     * Expects: every report runs on MySQL and returns charts with as many values as labels.
     */
    public function test_every_report_runs(): void
    {
        $this->history();

        foreach (Catalogue::all() as $report) {
            foreach ($report->charts($this->period) as $chart) {
                $chart = $chart->toArray();
                foreach ($chart['series'] as $series) {
                    $this->assertCount(count($chart['labels']), $series['data'], "{$report->name()}: {$series['label']}");
                }
                if ($chart['type'] === 'matrix') {
                    $this->assertCount(count($chart['rows']), $chart['values'], $report->name());
                }
            }
        }
    }

    /**
     * Expects: in the last complete week, the member's two passes on Monday (UTC: Monday evening
     * and just after midnight, still Monday in Toronto) are one visit, and the Wednesday evening
     * pass is another: 2 visits.
     */
    public function test_a_visit_is_one_key_fob_on_one_toronto_day(): void
    {
        $this->history();

        $chart = (new WeeklyVisits)->charts($this->period)[0]->toArray();

        $this->assertSame('2026-11-30', end($chart['labels']));
        $this->assertSame(2, end($chart['series'][0]['data']));
    }

    /**
     * Expects: the suspended member is counted as active (suspensions are for the Board only),
     * and the member who left is inactive.
     */
    public function test_a_suspended_member_counts_as_active(): void
    {
        $this->history();

        $chart = (new Statuses)->charts($this->period)[0]->toArray();
        $people = array_combine($chart['labels'], $chart['series'][0]['data']);

        $this->assertSame(['active' => 2, 'inactive' => 1], $people);
    }

    /**
     * Expects: both current members live in the lab's own postal area (N2H), within 3 km.
     */
    public function test_distance_uses_the_postal_area_table(): void
    {
        config(['statistics.small_ring' => 1]);   // with two members, every ring is "small"
        $this->history();

        $chart = (new Distance)->charts($this->period)[0]->toArray();

        $this->assertSame('0 to 3 km', $chart['labels'][0]);
        $this->assertSame(2, $chart['series'][0]['data'][0]);
    }

    /**
     * The yearly table under Interview outcomes. The three members were interviewed in May 2023,
     * January 2024 and March 2025, and all joined; nobody was interviewed in 2026. Today is in
     * December 2026, so 2026 runs January to November.
     *
     * Expects: one row per year from 2023 to 2026; 2026 is labelled as a part year and compared
     * with January to November 2025 (1 interview, so -1, -100%); a year with no change shows 0.
     */
    public function test_interview_outcomes_has_a_yearly_table(): void
    {
        $this->history();

        $rows = (new InterviewOutcomes)->tables($this->period)[0]->toArray()['rows'];

        $this->assertSame(['2023', '2024', '2025', '2026 (January to November)'], array_column($rows, 0));
        $this->assertSame(['2024', 1, '0', 1, '0', 0, '0'], $rows[1]);
        $this->assertSame(['2026 (January to November)', 0, '-1 (-100%)', 0, '-1 (-100%)', 0, '0'], $rows[3]);
    }

    /**
     * "Wipe and recompute" on the Statistics tables page, by a member with the developer tools
     * permission.
     *
     * Expects: it works every metric out as of today and says how many rows it wrote; the
     * build is recorded with who ran it.
     */
    public function test_a_developer_can_wipe_and_recompute_the_metrics(): void
    {
        $this->history();
        $developer = User::factory()->create(['status' => 'active']);
        $role = Role::query()->create(['name' => 'Developers', 'description' => '']);
        RolePermission::query()->create(['role_id' => $role->id, 'object' => 'dev', 'operation' => 'tools']);
        UserRole::query()->create(['user_id' => $developer->id, 'role_id' => $role->id]);

        $this->actingAs($developer)->post('/dev/metrics')->assertRedirect(route('metrics'))->assertSessionHas('metrics_done');

        $this->assertSame($developer->id, (int) Metrics::lastBuild()->user_id);
        $this->assertGreaterThan(0, DB::table('metrics')->where('name', 'members')->count());
    }
}
