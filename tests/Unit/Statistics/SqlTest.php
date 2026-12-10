<?php

namespace Tests\Unit\Statistics;

use App\Metrics\Register;
use App\Statistics\Catalogue;
use App\Statistics\Period;
use App\Statistics\Sql;
use InvalidArgumentException;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Report queries are plain SQL files with {name} marks for dates and numbers. Only dates and
 * numbers are ever filled in, never text, so nothing a member types can reach a query.
 */
final class SqlTest extends TestCase
{
    /** Expects: dates are quoted, numbers and lists of numbers are written as numbers, text is refused. */
    public function test_only_dates_and_numbers_are_filled_in(): void
    {
        $literal = new ReflectionMethod(Sql::class, 'literal');

        $this->assertSame("'2026-11-30'", $literal->invoke(null, now()->setDate(2026, 11, 30)));
        $this->assertSame('3', $literal->invoke(null, 3));
        $this->assertSame('1, 2, 3', $literal->invoke(null, [1, '2', 3]));
        $this->expectException(InvalidArgumentException::class);
        $literal->invoke(null, "2026-11-30' OR 1=1 --");
    }

    /**
     * Every {name} in every query file must be one the reports provide. Catches a typo in a
     * query before anyone opens the page.
     *
     * Expects: no unknown marks in app/Statistics/sql.
     */
    public function test_every_mark_in_the_queries_is_one_the_reports_fill_in(): void
    {
        $provided = array_merge(array_keys((new Period)->values()),
            ['doors', 'apps_from', 'apps_quarter', 'history_from', 'visits_from', 'laser', 'laser_from']);
        $unknown = [];
        foreach (glob(app_path('Statistics/sql/*.sql')) as $file) {
            preg_match_all('/\{([a-z_0-9]+)\}/', file_get_contents($file), $m);
            foreach (array_diff($m[1], $provided) as $name) {
                $unknown[] = basename($file).": {$name}";
            }
        }

        $this->assertSame([], $unknown);
    }

    /**
     * Expects: each report's name gives a unique page address, and each query file belongs to a
     * report or is in the metrics register (a series such as interviews each month, or a snapshot
     * such as the yearly interview table).
     */
    public function test_report_names_and_query_files_match_up(): void
    {
        $slugs = array_map(fn ($r) => $r->slug(), Catalogue::all());
        $this->assertSame(array_unique($slugs), $slugs, 'two reports share an address');

        $queries = array_map(fn ($f) => basename($f, '.sql'), glob(app_path('Statistics/sql/*.sql')));
        $series = array_filter(array_column(Register::SERIES, 'query'));
        $this->assertSame([], array_values(array_diff($queries, $slugs, $series, Register::SNAPSHOTS)), 'query files with no report or series');
    }
}
