<?php

namespace App\Watchdog;

use Illuminate\Database\Eloquent\Builder;

/**
 * The query builder for watchdog records: queries that change or remove rows are refused, so
 * WatchdogEntry::where(...)->delete() can't get round the models' own refusal. (Code that writes
 * with DB::table() directly is stopped only by the database account's grants.)
 */
final class InsertOnlyBuilder extends Builder
{
    public function update(array $values)
    {
        throw InsertOnly::refuse('update');
    }

    public function delete()
    {
        throw InsertOnly::refuse('delete');
    }

    public function forceDelete()
    {
        throw InsertOnly::refuse('forceDelete');
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw InsertOnly::refuse('increment');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw InsertOnly::refuse('decrement');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw InsertOnly::refuse('upsert');
    }
}
