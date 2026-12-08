<?php

namespace App\Watchdog;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One watchdog entry: someone looked at other members' information. Written only by
 * Watchdog::record(); never changed or removed.
 *
 * filters and targets are kept as the exact JSON text that was hashed, so the hash can be checked.
 */
final class WatchdogEntry extends Model
{
    use InsertOnlyRecord;

    protected $table = 'watchdog_entries';

    public $timestamps = false;

    protected $guarded = [];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function targetRows(): HasMany
    {
        return $this->hasMany(WatchdogTarget::class, 'watchdog_entry_id');
    }

    public function filterValues(): array
    {
        return json_decode($this->getRawOriginal('filters') ?? '{}', true) ?: [];
    }

    /** @return list<int> */
    public function targetIds(): array
    {
        return json_decode($this->getRawOriginal('targets') ?? '[]', true) ?: [];
    }
}
