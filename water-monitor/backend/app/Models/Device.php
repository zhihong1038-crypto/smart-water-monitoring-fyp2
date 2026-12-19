<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Device extends Model
{
    use HasFactory;

    protected $fillable = [
        'sub_unit_id', 'serial_number', 'name', 'token_hash', 'firmware_version',
        'pulses_per_litre', 'sim_scale', 'last_seen_at', 'is_online',
        'relay_state', 'desired_relay_state', 'relay_updated_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'relay_updated_at' => 'datetime',
            'is_online' => 'boolean',
            'relay_state' => 'boolean',
            'desired_relay_state' => 'boolean',
            'pulses_per_litre' => 'integer',
            'sim_scale' => 'float',
        ];
    }

    /** Generate a fresh bearer token; returns [plaintext, hash]. */
    public static function generateToken(): array
    {
        $plain = 'wtr_'.Str::random(48);

        return [$plain, hash('sha256', $plain)];
    }

    public static function findByToken(string $plain): ?self
    {
        return static::where('token_hash', hash('sha256', $plain))->first();
    }

    public function isOnline(): bool
    {
        return (bool) $this->is_online
            && $this->last_seen_at !== null
            && $this->last_seen_at->greaterThan(now()->subSeconds(90));
    }

    public function subUnit(): BelongsTo
    {
        return $this->belongsTo(SubUnit::class);
    }

    public function telemetry(): HasMany
    {
        return $this->hasMany(Telemetry::class);
    }

    public function rollups(): HasMany
    {
        return $this->hasMany(DailyRollup::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }
}
