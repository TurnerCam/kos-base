<?php

namespace Tests\Feature\Statistics;

use App\Models\User;
use App\Models\UserStatus;
use App\Statistics\Catalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Statistics: reports about the lab as a whole, listed under Statistics in the menu, for every
 * member with no special role. (Which members may see which reports is to be decided later.)
 *
 * The reports' queries are MySQL only; they are tested in the Statistics suite (tests/Statistics).
 * These tests cover the pages that run no query.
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
