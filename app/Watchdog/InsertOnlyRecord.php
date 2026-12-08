<?php

namespace App\Watchdog;

/** For watchdog models: a record can be created, never updated or deleted. */
trait InsertOnlyRecord
{
    public static function bootInsertOnlyRecord(): void
    {
        static::updating(fn () => throw InsertOnly::refuse('update'));
        static::deleting(fn () => throw InsertOnly::refuse('delete'));
    }

    public function newEloquentBuilder($query): InsertOnlyBuilder
    {
        return new InsertOnlyBuilder($query);
    }
}
