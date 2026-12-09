<?php

namespace Tests\Feature\Watchdog;

use App\Models\Key;
use App\Watchdog\Watchdog;
use App\Watchdog\WatchdogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The admin member pages (/users) under the watchdog: every look at another member's record, and
 * every change to it, is recorded with that member under "looked up". No reason is asked for;
 * reasons are for reports. Looking at your own record is not recorded.
 *
 * Why: the admin member pages show a member's address, phone, email, notes and status history.
 * Before this only the Member Activity report was in the watchdog, so viewing a member's record
 * left no trace of whom was looked at.
 */
final class MemberPagesTest extends TestCase
{
    use MakesWatchdogPeople;
    use RefreshDatabase;

    /** Someone allowed to manage members (the admin member pages). */
    private function admin()
    {
        return $this->member([['users', 'manage'], ['keys', 'manage']]);
    }

    /** @return list<array{string, list<int>}> each entry's action and the members it looked up */
    private function entries(): array
    {
        return WatchdogEntry::query()->orderBy('id')->get()->map(fn ($e) => [$e->action, $e->targetIds()])->all();
    }

    /**
     * An admin opens another member's page (/users/{id}/edit).
     *
     * Expects: one users.view entry, with that member under "looked up", and no reason; the
     * Board sees the member's name on the watchdog page.
     */
    public function test_viewing_a_members_page_records_who_was_looked_at(): void
    {
        $admin = $this->admin();
        $looked = $this->member();

        $this->actingAs($admin)->get("/users/{$looked->id}/edit")->assertOk();

        $this->assertSame([['users.view', [$looked->id]]], $this->entries());
        $entry = WatchdogEntry::query()->first();
        $this->assertSame([$admin->id, 'member', null], [(int) $entry->user_id, $entry->subject, $entry->reason]);
        $this->actingAs($this->boardMember())->get('/watchdog')->assertOk()->assertSee($looked->get_name());
    }

    /** Expects: opening your own page is not recorded. */
    public function test_viewing_your_own_page_is_not_recorded(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get("/users/{$admin->id}/edit")->assertOk();

        $this->assertSame([], $this->entries());
    }

    /**
     * Expects: the member list is recorded with the status shown and how many members it listed,
     * and no one under "looked up" (nobody was picked out).
     */
    public function test_the_member_list_is_recorded_with_how_many_it_showed(): void
    {
        $admin = $this->admin();
        $this->member();

        $this->actingAs($admin)->get('/users/index/active')->assertOk();

        $entry = WatchdogEntry::query()->sole();
        $this->assertSame(['users.list', 'members', ['status' => 'active'], 2, []],
            [$entry->action, $entry->subject, $entry->filterValues(), (int) $entry->row_count, $entry->targetIds()]);
    }

    /**
     * An admin saves another member's details, toggles one of their flags, and removes one of
     * their keys.
     *
     * Expects: each is recorded with that member under "looked up" (the save also records the
     * page it returns to); the flag entry says which flag.
     */
    public function test_changes_to_a_members_record_are_recorded(): void
    {
        $admin = $this->admin();
        $looked = $this->member();
        $key = Key::query()->forceCreate(['user_id' => $looked->id, 'rfid' => 'fob-1', 'description' => 'Fob']);

        $this->actingAs($admin)->put("/users/{$looked->id}", [
            'first_name' => 'Ada', 'last_name' => 'Example', 'first_preferred' => 'Ada', 'last_preferred' => 'Example',
            'email' => 'ada@example.com', 'address' => '1 Test St', 'city' => 'Kitchener', 'province' => 'Ontario', 'postal' => 'N2G 1A1',
        ])->assertRedirect("/users/{$looked->id}/edit");
        $this->actingAs($admin)->get("/users/{$looked->id}/toggle_flag/keys_disabled")->assertOk();
        $this->actingAs($admin)->get("/users/{$looked->id}/destroy_key/{$key->id}")->assertRedirect();

        $this->assertSame([
            ['users.edit', [$looked->id]],
            ['users.flag', [$looked->id]],
            ['users.key-remove', [$looked->id]],
        ], $this->entries());
        $this->assertSame(['flag' => 'keys_disabled'], WatchdogEntry::query()->where('action', 'users.flag')->sole()->filterValues());
    }

    /**
     * The name and email lookup (/users/check_attributes) is used by the membership application
     * form to spot returning members; anyone signed in can call it.
     *
     * Expects: every lookup is recorded with the member it found, and whether it came from the
     * application form, never the email or name typed in. The Board's page leaves out the
     * form's routine lookups unless asked, and always shows the others.
     */
    public function test_name_and_email_lookups_are_recorded_and_the_forms_are_left_out_of_the_page(): void
    {
        $interviewer = $this->member();
        $returning = $this->member();

        $this->actingAs($interviewer)->post('/users/check_attributes', ['email' => $returning->email, 'source' => 'application-form'])
            ->assertJson(['user_id' => $returning->id]);
        $this->actingAs($interviewer)->post('/users/check_attributes', ['first_name' => $returning->first_name, 'last_name' => $returning->last_name])
            ->assertJson(['user_id' => $returning->id]);

        $this->assertSame([['users.lookup', [$returning->id]], ['users.lookup', [$returning->id]]], $this->entries());
        $sources = WatchdogEntry::query()->orderBy('id')->get()->map(fn ($e) => $e->filterValues())->all();
        $this->assertSame([['by' => 'email', 'source' => 'application-form'], ['by' => 'name', 'source' => 'other']], $sources);
        $this->assertStringNotContainsString($returning->email, WatchdogEntry::query()->first()->filters);

        $board = $this->boardMember();
        $page = $this->actingAs($board)->get('/watchdog')->assertOk();
        $page->assertSee('1 routine lookups by the membership application form');
        $this->assertSame(1, substr_count($page->getContent(), 'users.lookup'), 'only the lookup from elsewhere');
        $all = $this->actingAs($board)->get('/watchdog?application_form=1')->assertOk();
        $this->assertSame(2, substr_count($all->getContent(), 'users.lookup'));
    }

    /** Expects: a member without the permission is refused, and nothing is recorded. */
    public function test_refused_requests_are_not_recorded(): void
    {
        $looked = $this->member();

        $this->actingAs($this->member())->get("/users/{$looked->id}/edit")->assertForbidden();

        $this->assertSame([], $this->entries());
    }

    /** Expects: the chain stays intact with the new kinds of entry in it. */
    public function test_the_chain_stays_intact(): void
    {
        $admin = $this->admin();
        $looked = $this->member();
        $this->actingAs($admin)->get('/users/index/all')->assertOk();
        $this->actingAs($admin)->get("/users/{$looked->id}/edit")->assertOk();

        $this->assertTrue(Watchdog::verify()['ok']);
    }
}
