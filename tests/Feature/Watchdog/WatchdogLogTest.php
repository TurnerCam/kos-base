<?php

namespace Tests\Feature\Watchdog;

use App\Watchdog\InsertOnly;
use App\Watchdog\Watchdog;
use App\Watchdog\WatchdogEntry;
use App\Watchdog\WatchdogTarget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The watchdog log: entries are only ever added, each chained to the one before by a hash, and
 * watchdog:verify detects an entry that was changed, removed or reordered afterwards.
 *
 * Why: the watchdog is the safeguard against people with access spying on members. Nobody is
 * exempt, including the people who run the server, so it must at least show when its history was
 * rewritten (best effort: the database account's grants are the other half, at the cutover).
 */
final class WatchdogLogTest extends TestCase
{
    use MakesWatchdogPeople;
    use RefreshDatabase;

    /**
     * Expects: an entry records who looked (with their roles at the time), from where, what, with
     * what filters, which members, how many records and why; it is chained to the previous entry;
     * and each member looked up gets a target row.
     */
    public function test_an_entry_records_who_looked_at_whom_and_why(): void
    {
        $board = $this->boardMember();
        $looked = $this->member();

        $first = Watchdog::record($this->request($board), 'report.run', 'member-activity', ['toDate' => '2026-12-01', 'fromDate' => '2026-11-01'], [$looked->id], 12, ['category' => 'incident', 'text' => 'Damaged saw blade on Saturday']);
        $second = Watchdog::record($this->request($board), 'watchdog.view', 'watchdog', ['page' => 1]);

        $this->assertSame($board->id, $first->user_id);
        $this->assertSame('["BoD"]', $first->actor_roles);
        $this->assertSame('203.0.113.7', $first->ip_address);
        $this->assertSame('{"fromDate":"2026-11-01","toDate":"2026-12-01"}', $first->getRawOriginal('filters'), 'filters are stored sorted, as hashed');
        $this->assertSame([$looked->id], $first->targetIds());
        $this->assertSame(['incident', 'Damaged saw blade on Saturday', 12], [$first->reason_category, $first->reason, $first->row_count]);
        $this->assertSame(Watchdog::GENESIS, $first->prev_hash);
        $this->assertSame($first->hash, $second->prev_hash);
        $this->assertSame([$looked->id], WatchdogTarget::query()->where('watchdog_entry_id', $first->id)->pluck('user_id')->all());
        $this->assertTrue(Watchdog::verify()['ok']);
        $this->artisan('watchdog:verify')->expectsOutputToContain($second->hash)->assertSuccessful();
    }

    /**
     * The app can't change or remove an entry: not through a model, and not with a query.
     *
     * Expects: every attempt throws, and the entry is unchanged.
     */
    public function test_entries_cannot_be_changed_or_removed_through_the_app(): void
    {
        $entry = Watchdog::record($this->request($this->boardMember()), 'report.run', 'member-activity', [], [$this->member()->id], 1, ['category' => 'other', 'text' => 'Checking the watchdog works']);

        $attempts = [
            'save' => fn () => tap(WatchdogEntry::query()->find($entry->id), fn ($e) => $e->reason = 'nothing to see')->save(),
            'delete' => fn () => WatchdogEntry::query()->find($entry->id)->delete(),
            'query update' => fn () => WatchdogEntry::query()->where('id', $entry->id)->update(['reason' => 'nothing to see']),
            'query delete' => fn () => WatchdogEntry::query()->where('id', $entry->id)->delete(),
            'target delete' => fn () => WatchdogTarget::query()->where('watchdog_entry_id', $entry->id)->delete(),
            'target save' => fn () => tap(WatchdogTarget::query()->first(), fn ($t) => $t->user_id = 0)->save(),
        ];
        foreach ($attempts as $name => $attempt) {
            try {
                $attempt();
                $this->fail("$name was allowed");
            } catch (InsertOnly) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('Checking the watchdog works', $entry->fresh()->reason);
        $this->assertTrue(Watchdog::verify()['ok']);
    }

    /**
     * Someone with direct database access edits a reason, removes an entry, removes the newest
     * entry, or removes a member from an entry's targets.
     *
     * Expects: watchdog:verify fails each time and says which entry and what happened.
     */
    public function test_verify_detects_direct_changes_to_the_database(): void
    {
        $tamperings = [
            'changed' => fn ($ids) => DB::table('watchdog_entries')->where('id', $ids[1])->update(['reason' => 'Routine check of the space']),
            'does not follow' => fn ($ids) => DB::table('watchdog_entries')->where('id', $ids[1])->delete(),
            'head of the chain' => fn ($ids) => DB::table('watchdog_entries')->where('id', $ids[2])->delete(),
            'members looked up' => fn ($ids) => DB::table('watchdog_targets')->where('watchdog_entry_id', $ids[0])->delete(),
        ];

        foreach ($tamperings as $expected => $tamper) {
            $this->refreshTables();
            $board = $this->boardMember();
            $ids = collect(range(1, 3))->map(fn ($i) => Watchdog::record($this->request($board), 'report.run', 'member-activity', ['run' => $i], [$this->member()->id], $i, ['category' => 'incident', 'text' => 'Looking into the broken bandsaw'])->id)->all();
            $this->assertTrue(Watchdog::verify()['ok'], 'intact before');

            $tamper($ids);

            $result = Watchdog::verify();
            $this->assertFalse($result['ok'], "$expected: detected");
            $this->assertStringContainsString($expected, $result['problem']);
            $this->artisan('watchdog:verify')->expectsOutputToContain('tampered with')->assertFailed();
        }
    }

    private function refreshTables(): void
    {
        DB::table('watchdog_targets')->truncate();
        DB::table('watchdog_entries')->truncate();
        DB::table('watchdog_chain')->update(['head_hash' => Watchdog::GENESIS, 'entries' => 0]);
    }

    private function request($user): Request
    {
        $request = Request::create('/reports/member-activity-report', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (test)']);
        $request->setUserResolver(fn () => $user);

        return $request;
    }
}
