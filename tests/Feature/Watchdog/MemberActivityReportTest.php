<?php

namespace Tests\Feature\Watchdog;

use App\Watchdog\Watchdog;
use App\Watchdog\WatchdogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Member Activity, the watchdog's first report: who swiped where, for one member or one tool, over a
 * date range. Board only (reports:all, or reports:member-activity), and every run and download is
 * logged in the watchdog with the reason given.
 *
 * Why: this report can follow one member's comings and goings. The Board agreed to try the
 * oversight model on it before any other identifying report comes back: allowed, but accountable.
 */
final class MemberActivityReportTest extends TestCase
{
    use MakesWatchdogPeople;
    use RefreshDatabase;

    private const RUN = ['fromDate' => '2026-11-01', 'toDate' => '2026-11-30', 'reason_category' => 'incident', 'reason' => 'Laser lens cracked on 14 November'];

    /**
     * Expects: the Board gets the form, with the watchdog's warning; a superuser who isn't on the
     * Board, and a member with reports access but not this report, get 403.
     */
    public function test_only_the_board_can_open_the_report(): void
    {
        $this->actingAs($this->boardMember())->get('/reports/member-activity-report')
            ->assertOk()->assertSee(config('watchdog.warning'))->assertSee('Run report');

        $this->actingAs($this->superuser())->get('/reports/member-activity-report')->assertForbidden();
        $this->actingAs($this->superuser())->post('/reports/member-activity-report', self::RUN + ['gatekeeper_id' => $this->tool('Laser')->id])->assertForbidden();
        $this->actingAs($this->member([['reports', 'manage'], ['reports', 'users']]))->get('/reports/member-activity-report')->assertForbidden();
        $this->assertSame(0, WatchdogEntry::query()->count(), 'refused attempts run nothing');
    }

    /**
     * Opening the form shows nothing and logs nothing; only a submitted run does.
     *
     * Expects: no watchdog entry after opening the form.
     */
    public function test_opening_the_form_is_not_a_run(): void
    {
        $this->actingAs($this->boardMember())->get('/reports/member-activity-report')->assertOk()->assertDontSee('Download CSV');

        $this->assertSame(0, WatchdogEntry::query()->count());
    }

    /**
     * A run must name a member or a tool, and give a reason category and at least 10 characters.
     *
     * Expects: each incomplete run is sent back with an error, and nothing is logged.
     */
    public function test_a_run_needs_a_member_or_tool_and_a_reason(): void
    {
        $board = $this->boardMember();
        $tool = $this->tool('Laser');

        $this->actingAs($board)->from('/reports/member-activity-report')->post('/reports/member-activity-report', self::RUN)
            ->assertRedirect('/reports/member-activity-report')->assertSessionHasErrors('member_id');
        $this->actingAs($board)->post('/reports/member-activity-report', ['reason' => ''] + self::RUN + ['gatekeeper_id' => $tool->id])->assertSessionHasErrors('reason');
        $this->actingAs($board)->post('/reports/member-activity-report', ['reason' => 'because'] + self::RUN + ['gatekeeper_id' => $tool->id])->assertSessionHasErrors('reason');
        $this->actingAs($board)->post('/reports/member-activity-report', ['reason_category' => 'curiosity'] + self::RUN + ['gatekeeper_id' => $tool->id])->assertSessionHasErrors('reason_category');

        $this->assertSame(0, WatchdogEntry::query()->count());
    }

    /**
     * A Board member looks up one member's activity.
     *
     * Expects: only that member's swipes in the date range (the last day included), and one watchdog
     * entry naming the Board member, the member looked up, the filters, the number of records and
     * the reason.
     */
    public function test_a_run_shows_only_what_was_asked_and_is_logged(): void
    {
        $board = $this->boardMember();
        $looked = $this->member();
        $other = $this->member();
        $laser = $this->tool('Laser');
        $this->swipe($looked, $laser, '2026-11-14 19:05:00');
        $this->swipe($looked, $laser, '2026-11-30 21:40:00');
        $this->swipe($looked, $laser, '2026-12-01 10:00:00');
        $this->swipe($other, $laser, '2026-11-14 19:10:00');

        $response = $this->actingAs($board)->post('/reports/member-activity-report', self::RUN + ['member_id' => $looked->id]);

        $response->assertOk()->assertSee('2 records')->assertSee('2026-11-30 21:40:00')->assertDontSee('2026-12-01 10:00:00');
        $this->assertSame([$looked->id], $response->viewData('data')->pluck('user_id')->unique()->values()->all(), 'only the member asked for');
        $entry = WatchdogEntry::query()->sole();
        $this->assertSame([$board->id, 'report.run', 'member-activity', 2], [$entry->user_id, $entry->action, $entry->subject, $entry->row_count]);
        $this->assertSame([$looked->id], $entry->targetIds());
        $this->assertSame(['fromDate' => '2026-11-01', 'gatekeeper_id' => null, 'member_id' => $looked->id, 'toDate' => '2026-11-30'], $entry->filterValues());
        $this->assertSame(['incident', 'Laser lens cracked on 14 November'], [$entry->reason_category, $entry->reason]);
        $this->assertTrue(Watchdog::verify()['ok']);
    }

    /**
     * Looking up who used a tool names no one in particular.
     *
     * Expects: everyone who used the tool is shown; the entry records the tool and no members
     * looked up.
     */
    public function test_a_tool_run_records_the_tool_not_the_people_in_it(): void
    {
        $laser = $this->tool('Laser');
        $this->swipe($this->member(), $laser, '2026-11-14 19:05:00');
        $this->swipe($this->member(), $laser, '2026-11-15 19:05:00');
        $this->swipe($this->member(), $this->tool('Lathe'), '2026-11-15 19:05:00');

        $this->actingAs($this->boardMember())->post('/reports/member-activity-report', self::RUN + ['gatekeeper_id' => $laser->id])->assertOk()->assertSee('2 records');

        $entry = WatchdogEntry::query()->sole();
        $this->assertSame([], $entry->targetIds());
        $this->assertSame($laser->id, $entry->filterValues()['gatekeeper_id']);
    }

    /**
     * Looking up only yourself isn't access to anyone else's information.
     *
     * Expects: the run works and nothing is logged.
     */
    public function test_looking_up_yourself_is_not_logged(): void
    {
        $board = $this->boardMember();
        $this->swipe($board, $this->tool('Laser'), '2026-11-14 19:05:00');

        $this->actingAs($board)->post('/reports/member-activity-report', self::RUN + ['member_id' => $board->id])->assertOk()->assertSee('1 record');

        $this->assertSame(0, WatchdogEntry::query()->count());
    }

    /**
     * The CSV download is the only export (copy, Excel, PDF and print were dropped: they ran in the
     * browser, where nothing could log them).
     *
     * Expects: a CSV of the same records, logged as its own report.export entry.
     */
    public function test_the_csv_download_is_logged_as_its_own_entry(): void
    {
        $looked = $this->member();
        $this->swipe($looked, $this->tool('Laser'), '2026-11-14 19:05:00');

        $response = $this->actingAs($this->boardMember())->post('/reports/member-activity-report/export', self::RUN + ['member_id' => $looked->id]);

        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("Timestamp,Name,Gatekeeper\n", $csv);
        $this->assertStringContainsString('2026-11-14 19:05:00', $csv);
        $entry = WatchdogEntry::query()->sole();
        $this->assertSame(['report.export', [$looked->id], 1], [$entry->action, $entry->targetIds(), $entry->row_count]);
    }
}
