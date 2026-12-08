<?php

namespace App\Watchdog;

use Illuminate\Database\Eloquent\Model;

/** One member looked up by a watchdog entry. Never changed or removed. */
final class WatchdogTarget extends Model
{
    use InsertOnlyRecord;

    protected $table = 'watchdog_targets';

    public $timestamps = false;

    protected $guarded = [];
}
