<?php

namespace App\Metrics;

use App\Statistics\Period;
use App\Statistics\Sql;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * Wipes the metrics tables and works every metric out again from the sensitive tables. Only
 * aggregates are written: no member ids, and nothing from today (figures cover complete days,
 * weeks and months before the day of the build). Everything is worked out first and then swapped
 * in at once, so a failed build leaves the last one in place.
 *
 * Each step's figures are described in Register. The door step runs on any database; the others
 * run the reports' MySQL queries (app/Statistics/sql).
 */
final class Builder
{
    public const STEPS = ['door', 'membership', 'interviews', 'laser', 'snapshots'];

    /**
     * @param  list<string>  $steps  only these steps (tests); the build replaces every metric either way
     * @return object the build's record in metric_builds
     */
    public function run(Period $period, ?int $userId = null, array $steps = self::STEPS): object
    {
        $started = CarbonImmutable::now();
        $clock = microtime(true);

        $rows = [];
        foreach ($steps as $step) {
            foreach ($this->{$step}($period) as $row) {
                $rows[] = $row;
            }
        }

        $id = DB::transaction(function () use ($rows, $period, $started, $clock, $userId) {
            DB::table('metrics')->delete();
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('metrics')->insert($chunk);
            }

            return DB::table('metric_builds')->insertGetId([
                'as_of' => $period->today->format('Y-m-d'),
                'started_at' => $started->format('Y-m-d H:i:s'),
                'finished_at' => CarbonImmutable::now()->format('Y-m-d H:i:s'),
                'seconds' => round(microtime(true) - $clock, 2),
                'rows' => count($rows),
                'user_id' => $userId,
            ]);
        });

        return DB::table('metric_builds')->find($id);
    }

    /**
     * Door use, from every successful pass at a door (doors are found by type, never by id), up
     * to the end of yesterday. Times are stored in UTC and counted in Toronto time; Toronto is
     * always a whole number of hours from UTC, so the lab's hour is worked out once per UTC hour.
     * Daily series run from the first day with a pass to yesterday, with a 0 for days without
     * any; the hourly series has only hours with a pass.
     *
     * @return list<array<string, mixed>>
     */
    private function door(Period $period): array
    {
        $timezone = config('statistics.timezone');
        $members = $fobs = $evening = $hourFobs = $labHour = [];

        $passes = DB::table('authentications')
            ->select('user_id', 'key_id', 'created_at')
            ->where('created_at', '<', $period->today->setTimezone('UTC')->format('Y-m-d H:i:s'))
            ->where('result', 'allow')
            ->whereIn('gatekeeper_id', DB::table('gatekeepers')->select('id')->where('type', 'doorway'))
            ->cursor();
        foreach ($passes as $pass) {
            $utcHour = substr((string) $pass->created_at, 0, 13);
            $hour = $labHour[$utcHour] ??= CarbonImmutable::parse($utcHour.':00:00', 'UTC')->setTimezone($timezone)->format('Y-m-d H');
            $day = substr($hour, 0, 10);
            $members[$day] ??= [];
            if ($pass->user_id > 0) {
                $members[$day][$pass->user_id] = true;
            }
            if ($pass->key_id > 0) {
                $fobs[$day][$pass->key_id] = true;
                $hourFobs[$hour][$pass->key_id] = true;
                if (in_array(substr($hour, 11, 2), ['18', '19'], true)) {
                    $evening[$day][$pass->key_id] = true;
                }
            }
        }
        if ($members === []) {
            return [];
        }

        $rows = [];
        $yesterday = $period->today->subDay();
        for ($day = CarbonImmutable::parse(min(array_keys($members))); $day <= $yesterday; $day = $day->addDay()) {
            $key = $day->format('Y-m-d');
            $rows[] = self::row('door_visits', 'day', $key, count($members[$key] ?? []));
            $rows[] = self::row('door_fobs', 'day', $key, count($fobs[$key] ?? []));
            $rows[] = self::row('door_evening_fobs', 'day', $key, count($evening[$key] ?? []));
        }
        ksort($hourFobs);
        foreach ($hourFobs as $hour => $keys) {
            $rows[] = self::row('door_fobs_by_hour', 'hour', $hour.':00:00', count($keys));
        }

        return $rows;
    }

    /** Members, joining and leaving each month, from the Membership report's query. */
    private function membership(Period $period): array
    {
        $first = DB::table('user_statuses')->min('created_at');
        $from = $first ? CarbonImmutable::parse($first)->startOfMonth() : $period->monthStart();
        $columns = ['members_at_month_end' => 'members', 'of_which_on_hiatus' => 'members_on_hiatus', 'joined' => 'members_joined', 'left' => 'members_left'];

        $rows = [];
        foreach (Sql::rows('membership', ['history_from' => $from] + $period->values()) as $month) {
            foreach ($columns as $column => $name) {
                $rows[] = self::row($name, 'month', $month['month'].'-01', $month[$column]);
            }
        }

        return $rows;
    }

    /** Interviews each month, from the interviews query. */
    private function interviews(Period $period): array
    {
        return array_map(
            fn ($month) => self::row('interviews', 'month', $month['month'].'-01', $month['interviews']),
            Sql::rows('interviews', ['apps_from' => self::firstApplicationMonth($period)] + $period->values()),
        );
    }

    /** Laser Cutter sessions each week from its first use, from the Laser use report's query. */
    private function laser(Period $period): array
    {
        $laser = (int) DB::table('gatekeepers')->where('name', 'Laser Cutter')->value('id');
        if ($laser === 0) {
            return [];
        }
        $first = DB::table('authentications')->where('gatekeeper_id', $laser)->where('result', 'allow')->min('created_at');
        $from = $first ? CarbonImmutable::parse($first)->startOfWeek(CarbonImmutable::MONDAY) : $period->weekStart();

        return array_map(
            fn ($week) => self::row('laser_sessions', 'week', $week['week_start'], $week['sessions']),
            Sql::rows('laser-use', ['laser' => $laser, 'laser_from' => $from] + $period->values()),
        );
    }

    /** The first month with an application (or the last complete month when there are none). */
    private static function firstApplicationMonth(Period $period): CarbonImmutable
    {
        $first = DB::table('form_submissions')->where('special_form', 'new_user_app')->min('created_at');

        return $first ? CarbonImmutable::parse($first)->startOfMonth() : $period->monthStart();
    }

    /** Each snapshot report's breakdown, from its query. */
    private function snapshots(Period $period): array
    {
        $first = self::firstApplicationMonth($period);
        $applications = ['apps_quarter' => $first->startOfQuarter(), 'apps_from' => $first];
        $rows = [];
        foreach (Register::SNAPSHOTS as $name) {
            $extra = in_array($name, ['retention', 'interview-outcomes', 'interview-years'], true) ? $applications : [];
            foreach (self::snapshotRows($name, Sql::rows($name, $extra + $period->values())) as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * A query's rows as snapshot metrics: one metric per row and number column, named
     * "<snapshot>.<column>", with the row's text columns as its labels. A column is text when
     * any row has a value in it that is not a number (a name, a date, "2024 Q1").
     *
     * @param  list<array<string, mixed>>  $queryRows
     * @return list<array<string, mixed>>
     */
    public static function snapshotRows(string $name, array $queryRows): array
    {
        $text = [];
        foreach ($queryRows as $row) {
            foreach ($row as $column => $value) {
                if ($value !== null && ! is_numeric($value)) {
                    $text[$column] = true;
                }
            }
        }

        $rows = [];
        foreach ($queryRows as $position => $row) {
            $labels = array_intersect_key($row, $text);
            foreach (array_diff_key($row, $text) as $column => $value) {
                $rows[] = self::row("{$name}.{$column}", 'snapshot', null, $value, $position, $labels ?: null);
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> one metrics row; every row has the same columns, for bulk inserts */
    private static function row(string $name, string $period, ?string $startsAt, mixed $value, ?int $position = null, ?array $labels = null): array
    {
        if ($value !== null && ! is_numeric($value)) {
            throw new UnexpectedValueException("The metric {$name} is not a number.");
        }
        if ($startsAt !== null && strlen($startsAt) === 10) {
            $startsAt .= ' 00:00:00';
        }

        return [
            'name' => $name,
            'period' => $period,
            'starts_at' => $startsAt,
            'position' => $position,
            'labels' => $labels === null ? null : json_encode($labels),
            'value' => $value,
        ];
    }
}
