<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class DailyRollup extends Model
{
    protected $fillable = [
        'device_id', 'date', 'total_litres', 'peak_lpm',
        'active_minutes', 'leak_litres', 'samples',
    ];

    protected function casts(): array
    {
        return [
            'total_litres' => 'float',
            'peak_lpm' => 'float',
            'active_minutes' => 'integer',
            'leak_litres' => 'float',
            'samples' => 'integer',
        ];
    }

    /**
     * Normalise the rollup date to Y-m-d on write.
     *
     * SQLite stores dates as text. Without this, Eloquent's date cast writes
     * "2026-10-25 00:00:00" while updateOrCreate() looks up "2026-10-25", so
     * the unique(device_id, date) index fires on the second ingest.
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value === null ? null : Carbon::parse($value)->startOfDay(),
            set: fn ($value) => $value === null ? null : Carbon::parse($value)->toDateString(),
        );
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
