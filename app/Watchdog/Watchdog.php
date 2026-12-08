<?php

namespace App\Watchdog;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The watchdog: records who looked at other members' information, when and why. It is separate from
 * the audit log (which records changes), and nobody is exempt, whatever their role.
 *
 * Each entry is chained to the one before it by a SHA-256 hash of its contents and the previous
 * hash, so changing, removing or reordering entries afterwards can be detected by verify(). The hash
 * of the newest entry (the head) is also kept in watchdog_chain, which catches removed newest entries.
 * Detecting a change needs a copy of the head from outside kOS: watchdog:verify prints it, and the
 * planned Board digest will carry it.
 */
final class Watchdog
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * Records that the signed-in member looked at other members' information.
     *
     * @param  string  $action  what they did, e.g. report.run, report.export, watchdog.view
     * @param  string  $subject  what they looked at, e.g. member-activity
     * @param  array<string, mixed>  $filters  the choices that decided what they saw
     * @param  list<int>  $targets  the members they looked up by name (not everyone in the results)
     * @param  array{category: string, text: string}|null  $reason  the reason they gave, for reports
     */
    public static function record(Request $request, string $action, string $subject, array $filters = [], array $targets = [], ?int $rowCount = null, ?array $reason = null): WatchdogEntry
    {
        /** @var User $actor */
        $actor = $request->user();
        $targets = array_values(array_unique(array_map('intval', $targets)));
        sort($targets);
        ksort($filters);

        $fields = [
            'created_at' => now()->format('Y-m-d H:i:s'),
            'user_id' => $actor?->id,
            'actor_roles' => self::json($actor ? $actor->roles(true)->orderBy('name')->pluck('name')->all() : []),
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'action' => $action,
            'subject' => $subject,
            'filters' => self::json((object) $filters),
            'targets' => self::json($targets),
            'row_count' => $rowCount,
            'reason_category' => $reason['category'] ?? null,
            'reason' => $reason['text'] ?? null,
        ];

        return DB::transaction(function () use ($fields, $targets) {
            // Lock the chain so entries are added one after another.
            $chain = DB::table('watchdog_chain')->where('id', 1)->lockForUpdate()->first();
            $fields['prev_hash'] = $chain->head_hash;
            $fields['hash'] = self::hash($fields);

            $entry = WatchdogEntry::query()->create($fields);
            foreach ($targets as $userId) {
                WatchdogTarget::query()->create(['watchdog_entry_id' => $entry->id, 'user_id' => $userId, 'created_at' => $fields['created_at']]);
            }
            DB::table('watchdog_chain')->where('id', 1)->update(['head_hash' => $fields['hash'], 'entries' => $chain->entries + 1, 'updated_at' => $fields['created_at']]);

            return $entry;
        });
    }

    /**
     * Checks every entry against its hash and the chain.
     *
     * @return array{ok: bool, entries: int, head: string, problem: ?string, entry_id: ?int}
     */
    public static function verify(): array
    {
        $prev = self::GENESIS;
        $count = 0;
        $problem = null;
        $at = null;

        foreach (DB::table('watchdog_entries')->orderBy('id')->lazyById(500) as $row) {
            $fields = (array) $row;
            if ($fields['prev_hash'] !== $prev) {
                [$problem, $at] = ['it does not follow the entry before it (an entry was removed, added or reordered)', $row->id];
                break;
            }
            if (self::hash($fields) !== $fields['hash']) {
                [$problem, $at] = ['its contents do not match its hash (it was changed)', $row->id];
                break;
            }
            $targets = DB::table('watchdog_targets')->where('watchdog_entry_id', $row->id)->orderBy('user_id')->pluck('user_id')->map('intval')->all();
            if ($targets !== json_decode($fields['targets'], true)) {
                [$problem, $at] = ['its list of members looked up was changed', $row->id];
                break;
            }
            $prev = $fields['hash'];
            $count++;
        }

        $chain = DB::table('watchdog_chain')->where('id', 1)->first();
        if ($problem === null && ($chain === null || $chain->head_hash !== $prev || (int) $chain->entries !== $count)) {
            $problem = 'the newest entries do not match the recorded head of the chain (entries were removed or added)';
        }

        return ['ok' => $problem === null, 'entries' => $count, 'head' => $chain->head_hash ?? $prev, 'problem' => $problem, 'entry_id' => $at];
    }

    /** The hash of an entry: everything it records, and the hash of the entry before it. */
    public static function hash(array $fields): string
    {
        $content = [];
        foreach (['created_at', 'user_id', 'actor_roles', 'ip_address', 'user_agent', 'action', 'subject', 'filters', 'targets', 'row_count', 'reason_category', 'reason'] as $key) {
            $value = $fields[$key] ?? null;
            $content[$key] = $value === null ? null : (string) $value;
        }

        return hash('sha256', $fields['prev_hash']."\n".self::json($content));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
