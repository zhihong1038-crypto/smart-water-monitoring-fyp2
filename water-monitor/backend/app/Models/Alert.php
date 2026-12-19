<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    protected $fillable = [
        'device_id', 'sub_unit_id', 'type', 'severity', 'detected_at',
        'peak_lpm', 'estimated_litres', 'estimated_cost', 'status',
        'acknowledged_by', 'acknowledged_at', 'message', 'ai_explanation', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'detected_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'peak_lpm' => 'float',
            'estimated_litres' => 'float',
            'estimated_cost' => 'float',
            'meta' => 'array',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function subUnit(): BelongsTo
    {
        return $this->belongsTo(SubUnit::class);
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
