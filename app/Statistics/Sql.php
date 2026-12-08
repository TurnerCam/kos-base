<?php

namespace App\Statistics;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Runs a report's query from app/Statistics/sql. Queries are plain MySQL that can also be pasted
 * into a database client; {name} marks a value filled in here (dates, numbers, lists of numbers).
 * Only dates and numbers are filled in, never text, so nothing a member types reaches the SQL.
 *
 * {doors} is always available: the ids of the lab's doors, found by gatekeeper type.
 */
final class Sql
{
    /**
     * @param  array<string, CarbonInterface|int|float|list<int>>  $values
     * @return list<array<string, mixed>>
     */
    public static function rows(string $query, array $values = []): array
    {
        $sql = file_get_contents(__DIR__."/sql/{$query}.sql");
        $values['doors'] ??= DB::table('gatekeepers')->where('type', 'doorway')->pluck('id')->all() ?: [0];

        $sql = preg_replace_callback('/\{([a-z_0-9]+)\}/', function ($m) use ($values, $query) {
            if (! array_key_exists($m[1], $values)) {
                throw new InvalidArgumentException("The {$query} query needs a value for {{$m[1]}}.");
            }

            return self::literal($values[$m[1]]);
        }, $sql);

        return array_map(fn ($row) => (array) $row, DB::select($sql));
    }

    private static function literal(mixed $value): string
    {
        return match (true) {
            $value instanceof CarbonInterface => "'".$value->format('Y-m-d')."'",
            is_array($value) => implode(', ', array_map(fn ($v) => (string) (int) $v, $value)),
            is_int($value), is_float($value) => (string) $value,
            default => throw new InvalidArgumentException('Only dates, numbers and lists of numbers go into a query.'),
        };
    }
}
