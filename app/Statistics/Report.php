<?php

namespace App\Statistics;

use Illuminate\Support\Str;

/**
 * One statistics report: a question about the lab, answered with one or more charts. Reports
 * show totals and groups only, never a member's own records.
 */
abstract class Report
{
    /** A short, easy name, also used in the page address. */
    abstract public function name(): string;

    /** The question the report answers. */
    abstract public function question(): string;

    /** Which section of the statistics page it is listed in. */
    abstract public function group(): string;

    /** How to read it: what is counted, and what is not. */
    abstract public function about(): string;

    /** @return list<Chart> */
    abstract public function charts(Period $period): array;

    public function slug(): string
    {
        return Str::slug($this->name());
    }

    /** A placeholder has no charts yet, only a note on what it will show. */
    public function isPlaceholder(): bool
    {
        return false;
    }

    /**
     * Runs one of the queries in app/Statistics/sql with the period's values.
     *
     * @param  array<string, mixed>  $extra
     * @return list<array<string, mixed>>
     */
    protected function rows(string $query, Period $period, array $extra = []): array
    {
        return Sql::rows($query, $extra + $period->values());
    }

    /**
     * One column of a query's rows, as numbers (null stays null).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<int|float|null>
     */
    protected static function numbers(array $rows, string $column): array
    {
        return array_map(fn ($row) => $row[$column] === null ? null : $row[$column] + 0, $rows);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    protected static function labels(array $rows, string $column): array
    {
        return array_map(fn ($row) => (string) $row[$column], $rows);
    }

    /**
     * A centred moving average over $window values (fewer at the ends).
     *
     * @param  list<int|float>  $values
     * @return list<float>
     */
    protected static function movingAverage(array $values, int $window = 13): array
    {
        $half = intdiv($window, 2);
        $out = [];
        foreach (array_keys($values) as $i) {
            $slice = array_slice($values, max(0, $i - $half), $window - max(0, $half - $i));
            $out[] = round(array_sum($slice) / max(1, count($slice)), 1);
        }

        return $out;
    }

    public const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /** @return list<string> 12am, 1am ... 11pm */
    protected static function hours(): array
    {
        return array_map(fn ($h) => (($h % 12) ?: 12).($h < 12 ? 'am' : 'pm'), range(0, 23));
    }

    /**
     * A day-of-week by hour grid from rows with day_number (1 = Monday) and hour_starting.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<list<float>>
     */
    protected static function weekGrid(array $rows, string $column): array
    {
        $grid = array_fill(0, 7, array_fill(0, 24, 0.0));
        foreach ($rows as $row) {
            $grid[(int) $row['day_number'] - 1][(int) $row['hour_starting']] = (float) $row[$column];
        }

        return $grid;
    }

    /** Where outside data comes from, when a report uses any. */
    public function credits(): ?string
    {
        return null;
    }
}
