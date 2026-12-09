<?php

namespace App\Metrics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reads the metrics tables (see Register for what is in them, and Builder for how they are made).
 * Times are in the lab's time zone, as stored.
 */
final class Metrics
{
    /** The latest build, or null when the metrics have never been worked out. */
    public static function lastBuild(): ?object
    {
        return DB::table('metric_builds')->orderByDesc('id')->first();
    }

    /**
     * A series' values from $from up to (not including) $to, keyed by the start of each period:
     * "2026-11-30" for days, weeks and months, "2026-11-30 18" for hours. Periods with no row
     * are left out; for every series but door_fobs_by_hour that means there was nothing to count
     * before the series starts.
     *
     * @return array<string, float>
     */
    public static function series(string $name, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $length = Register::SERIES[$name]['period'] === 'hour' ? 13 : 10;
        $values = [];
        foreach (DB::table('metrics')->where('name', $name)
            ->where('starts_at', '>=', $from->format('Y-m-d H:i:s'))
            ->where('starts_at', '<', $to->format('Y-m-d H:i:s'))
            ->orderBy('starts_at')->get(['starts_at', 'value']) as $row) {
            $values[substr((string) $row->starts_at, 0, $length)] = (float) $row->value;
        }

        return $values;
    }

    /** The start of a series' first period, or null when it has none. */
    public static function first(string $name): ?CarbonImmutable
    {
        $first = DB::table('metrics')->where('name', $name)->min('starts_at');

        return $first === null ? null : CarbonImmutable::parse($first, config('statistics.timezone'));
    }

    /**
     * A snapshot's rows, in order, as its query returned them: its labels, and each of its
     * values as a whole number or a decimal (or null).
     *
     * @return list<array<string, mixed>>
     */
    public static function snapshot(string $name): array
    {
        $rows = [];
        foreach (DB::table('metrics')->where('period', 'snapshot')->where('name', 'like', $name.'.%')
            ->orderBy('position')->orderBy('id')->get() as $metric) {
            $rows[$metric->position] ??= $metric->labels === null ? [] : json_decode($metric->labels, true);
            $rows[$metric->position][substr($metric->name, strlen($name) + 1)] = self::number($metric->value);
        }

        return array_values($rows);
    }

    private static function number(mixed $value): int|float|null
    {
        if ($value === null) {
            return null;
        }
        $number = (float) $value;

        return floor($number) === $number ? (int) $number : $number;
    }
}
