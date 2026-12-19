<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SubUnit extends Model
{
    use HasFactory;

    protected $fillable = [
        'houseowner_id', 'resident_id', 'name', 'code', 'location',
        'monthly_limit_litres', 'warning_percent', 'ai_enabled', 'auto_shutoff_enabled',
        'leak_threshold_lpm', 'continuous_flow_minutes', 'night_start', 'night_end',
    ];

    protected function casts(): array
    {
        return [
            'monthly_limit_litres' => 'float',
            'warning_percent' => 'integer',
            'ai_enabled' => 'boolean',
            'auto_shutoff_enabled' => 'boolean',
            'leak_threshold_lpm' => 'float',
            'continuous_flow_minutes' => 'integer',
        ];
    }

    public function houseowner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'houseowner_id');
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resident_id');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function primaryDevice(): HasOne
    {
        return $this->hasOne(Device::class)->latestOfMany();
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    public function isAccessibleBy(User $user): bool
    {
        return $user->isHouseowner()
            ? (int) $this->houseowner_id === (int) $user->id
            : (int) $this->resident_id === (int) $user->id;
    }

    public function aiInsights(): HasMany
    {
        return $this->hasMany(AiInsight::class);
    }
}
