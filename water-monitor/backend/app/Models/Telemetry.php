<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Telemetry extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'int';

    protected $table = 'telemetry';

    protected $fillable = [
        'id', 'device_id', 'recorded_at', 'pulses', 'litres', 'flow_lpm',
        'relay_state', 'rssi', 'source', 'meta', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'litres' => 'float',
            'flow_lpm' => 'float',
            'relay_state' => 'boolean',
            'rssi' => 'integer',
            'meta' => 'array',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
