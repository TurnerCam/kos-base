<?php

namespace Tests\Feature\Statistics;

use App\Metrics\Register;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;
use App\Statistics\Catalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Statistics: reports about the lab as a whole, listed under Statistics in the menu, for every
 * member with no special role. (Which members may see which reports is to be decided later.)
 *
 * The reports read the metrics tables (App\Metrics), worked out by MySQL queries that are tested in
 * the Statistics suite (tests/Statistics). These tests cover the pages that need no figures.
 */
final class StatisticsPagesTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        $member = User::factory()->active()->create();
        UserStatus::query()->create(['user_id' => $member->id, 'status' => UserStatus::STATUS_ACTIVE, 'updated_by' => 0]);

        return $member;
    }

    // A member whose role holds only the developer tools permission.
    private function developer(): User
    {
        $user = $this->member();
        $role = Role::query()->create(['name' => 'Developers', 'description' => '']);
        RolePermission::query()->create(['role_id' => $role->id, 'object' => 'dev', 'operation' => 'tools']);
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $role->id]);

        return $user;
    }

    /**
     * Expects: a member with no roles sees the Statistics link in the menu and every report on
     * the Statistics page, each linking to its own page.
     */
    public function test_any_member_can_see_every_report_listed(): void
    {
        $response = $this->actingAs($this->member())->get('/statistics')->assertOk();

        $response->assertSee('href="'.url('/statistics').'"', false);
        foreach (Catalogue::all() as $report) {
            $response->assertSee($report->name())->assertSee(route('statistics.show', $report->slug()), false);
        }
    }

    /**
     * Expects: each planned report's page says what it will show, and draws no chart.
     */
    public function test_planned_reports_say_what_they_will_show(): void
    {
        $member = $this->member();
        foreach (array_filter(Catalogue::all(), fn ($r) => $r->isPlaceholder()) as $report) {
            $this->actingAs($member)->get("/statistics/{$report->slug()}")->assertOk()
                ->assertSee('Coming later')->assertSee($report->about())->assertDontSee('data-kos-chart', false);
        }
    }

    /**
     * Before the metrics tables have ever been worked out, a report has nothing to read.
     *
     * Expects: the page says so and draws no chart; only a member with the developer tools
     * permission is pointed to the page that works them out.
     */
    public function test_a_report_says_when_the_figures_are_not_worked_out_yet(): void
    {
        $report = Catalogue::find('tenure');

        $this->actingAs($this->member())->get("/statistics/{$report->slug()}")->assertOk()
            ->assertSee('Not worked out yet')->assertDontSee('data-kos-chart', false)->assertDontSee(route('metrics'), false);
        $this->actingAs($this->developer())->get("/statistics/{$report->slug()}")->assertOk()
            ->assertSee(route('metrics'), false);
    }

    /**
     * Expects: the Statistics tables page (wipe and recompute) is for the developer tools
     * permission only: other members get "forbidden" and can't run it; a developer sees every
     * metric in the register and the button.
     */
    public function test_only_developers_can_see_and_rebuild_the_statistics_tables(): void
    {
        $member = $this->member();
        $this->actingAs($member)->get('/dev/metrics')->assertForbidden();
        $this->actingAs($member)->post('/dev/metrics')->assertForbidden();
        $this->assertSame(0, DB::table('metric_builds')->count());

        $page = $this->actingAs($this->developer())->get('/dev/metrics')->assertOk()->assertSee('Wipe and recompute');
        foreach ([...array_keys(Register::SERIES), ...Register::SNAPSHOTS] as $name) {
            $page->assertSee($name);
        }
    }

    /**
     * The query each snapshot or series is worked out from can be read on its own page.
     *
     * Expects: a developer sees the raw SQL, as in the file, linked from the Statistics tables
     * page; other members get "forbidden"; a name that is not a query in the register is "not
     * found", so no other file can be shown.
     */
    public function test_developers_can_read_the_raw_sql_behind_each_metric(): void
    {
        $developer = $this->developer();

        $this->actingAs($developer)->get('/dev/metrics')->assertSee(route('metrics.sql', 'tenure'), false)
            ->assertSee(route('metrics.sql', 'membership'), false);
        $this->actingAs($developer)->get('/dev/metrics/sql/tenure')->assertOk()
            ->assertSee(file_get_contents(app_path('Statistics/sql/tenure.sql')));
        $this->actingAs($this->member())->get('/dev/metrics/sql/tenure')->assertForbidden();
        $this->actingAs($developer)->get('/dev/metrics/sql/weekly-visits')->assertNotFound();
        $this->actingAs($developer)->get('/dev/metrics/sql/no-such-query')->assertNotFound();
    }

    /** Expects: an address that is not a report is "not found". */
    public function test_an_unknown_report_is_not_found(): void
    {
        $this->actingAs($this->member())->get('/statistics/no-such-report')->assertNotFound();
    }

    /**
     * The dashboard's chart (Member visits per day) is drawn by Chart.js 4, served by kOS itself.
     *
     * Expects: the dashboard has a chart for Chart.js to draw, with its 30-to-360-day slider, and
     * loads Chart.js and the heat map plugin from kOS, not from another site.
     */
    public function test_the_dashboard_chart_uses_chartjs_served_by_kos(): void
    {
        $page = $this->actingAs($this->member())->get('/')->assertOk();

        $page->assertSee('data-kos-chart', false)
            ->assertSee(asset('vendor/chartjs/chart.umd.min.js'), false)
            ->assertSee(asset('vendor/chartjs/chartjs-chart-matrix.min.js'), false)
            ->assertDontSee('unpkg.com', false)
            ->assertSee('data-kos-window', false);
    }

    /**
     * Expects: the postal area table is loaded by its migration (GeoNames, 1,653 areas and codes),
     * with the lab's own area in it.
     */
    public function test_the_postal_area_table_is_loaded(): void
    {
        $this->assertSame(1653, DB::table('postal_centres')->count());
        $this->assertSame('ON', DB::table('postal_centres')->where('code', 'N2H')->value('province'));
    }
}
