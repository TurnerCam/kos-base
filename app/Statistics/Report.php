<?php

namespace App\Statistics;

use App\Metrics\Metrics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * One statistics report: a question about the lab, answered with one or more charts. Reports
 * show totals and groups only, never a member's own records. They read only the metrics tables
 * (App\Metrics), never the tables about members.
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
     * A snapshot's rows from the metrics tables (App\Metrics): what the report's query in
     * app/Statistics/sql returned when the metrics were last worked out.
     *
     * @return list<array<string, mixed>>
     */
    protected function rows(string $snapshot): array
    {
        return Metrics::snapshot($snapshot);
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
     * A day-of-week by hour grid (Monday first) of the key fobs at the doors in each hour, added
     * up from $from up to (not including) $to.
     *
     * @return list<list<float>>
     */
    protected static function doorHours(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $grid = array_fill(0, 7, array_fill(0, 24, 0.0));
        $weekday = [];
        foreach (Metrics::series('door_fobs_by_hour', $from, $to) as $hour => $fobs) {
            $day = substr($hour, 0, 10);
            $weekday[$day] ??= CarbonImmutable::parse($day)->dayOfWeekIso - 1;
            $grid[$weekday[$day]][(int) substr($hour, 11, 2)] += $fobs;
        }

        return $grid;
    }

    /** @return list<Table> tables shown under the charts */
    public function tables(Period $period): array
    {
        return [];
    }

    /** Where outside data comes from, when a report uses any. */
    public function credits(): ?string
    {
        return null;
    }
}
