<?php

namespace Tests\Feature\Watchdog;

use App\Watchdog\WatchdogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Board's watchdog page (/watchdog): every entry, who was looked up and why, and whether the
 * record is intact. Reading it is logged too, since it shows who was looked up.
 */
final class WatchdogPageTest extends TestCase
{
    use MakesWatchdogPeople;
    use RefreshDatabase;

    /**
     * Expects: the Board sees the run with the member's name and the reason, and an intact chain;
     * opening the page adds a watchdog.view entry.
     */
    public function test_the_board_sees_who_looked_at_whom_and_why(): void
    {
        $board = $this->boardMember();
        $looked = $this->member();
        $this->actingAs($board)->post('/reports/member-activity-report', ['fromDate' => '2026-11-01', 'toDate' => '2026-11-30', 'member_id' => $looked->id, 'reason_category' => 'member-request', 'reason' => 'Member asked for their own visit history'])->assertOk();

        $this->actingAs($board)->get('/watchdog')->assertOk()
            ->assertSee($looked->get_name())->assertSee('Request from the member: Member asked for their own visit history')
            ->assertSee('entries match their hashes');

        $this->assertSame(['report.run', 'watchdog.view'], WatchdogEntry::query()->orderBy('id')->pluck('action')->all());
    }

    /**
     * Expects: a superuser who isn't on the Board, and an ordinary member, get 403.
     */
    public function test_only_the_board_can_read_the_watchdog(): void
    {
        $this->actingAs($this->superuser())->get('/watchdog')->assertForbidden();
        $this->actingAs($this->member())->get('/watchdog')->assertForbidden();
        $this->assertSame(0, WatchdogEntry::query()->count(), 'refused attempts are not logged as views');
    }

    /**
     * The menu builds once per request, so each case gets its own test (one user each).
     *
     * Expects: a superuser who isn't on the Board sees no Watchdog link in the menu.
     */
    public function test_the_menu_link_is_hidden_from_a_superuser_who_is_not_on_the_board(): void
    {
        $this->actingAs($this->superuser())->get('/reports')->assertOk()->assertDontSee('href="'.url('/watchdog').'"', false);
    }

    /** Expects: the Board sees the Watchdog link in the menu. */
    public function test_the_menu_link_is_shown_to_the_board(): void
    {
        $this->actingAs($this->boardMember())->get('/reports')->assertOk()->assertSee('href="'.url('/watchdog').'"', false);
    }

    /**
     * Expects: after an entry is edited directly in the database, the page says the watchdog has
     * been tampered with.
     */
    public function test_the_page_shows_when_the_record_was_tampered_with(): void
    {
        $board = $this->boardMember();
        $this->actingAs($board)->post('/reports/member-activity-report', ['fromDate' => '2026-11-01', 'toDate' => '2026-11-30', 'gatekeeper_id' => $this->tool('Laser')->id, 'reason_category' => 'incident', 'reason' => 'Laser lens cracked on 14 November'])->assertOk();
        DB::table('watchdog_entries')->update(['reason' => 'Routine check']);

        $this->actingAs($board)->get('/watchdog')->assertOk()->assertSee('The watchdog has been tampered with');
    }
}
