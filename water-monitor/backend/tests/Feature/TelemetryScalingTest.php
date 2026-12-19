<?php

namespace Tests\Feature;

use App\Models\Telemetry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelemetryScalingTest extends TestCase
{
    use RefreshDatabase;

    public function test_ingest_multiplies_litres_and_flow_by_sim_scale(): void
    {
        $owner = User::create([
            'name' => 'Scale Owner',
            'email' => 'scale@example.test',
            'role' => 'houseowner',
            'password' => bcrypt('password'),
        ]);

        $unit = $owner->subUnitsOwned()->create([
            'name' => 'Scale unit',
            'monthly_limit_litres' => 12000,
            'leak_threshold_lpm' => 0.3,
            'continuous_flow_minutes' => 5,
        ]);

        $device = $unit->devices()->create([
            'serial_number' => 'SCALE-1',
            'name' => 'Scale node',
            'token_hash' => hash('sha256', 'scale-token'),
            'sim_scale' => 6.0,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer scale-token')->postJson('/api/v1/telemetry', [
            'readings' => [[
                'pulses' => 5880,
                'litres' => 1.0,
                'flow_lpm' => 1.5,
                'relay_state' => true,
            ]],
        ]);

        $response->assertOk()->assertJsonPath('ok', true);

        $row = Telemetry::where('device_id', $device->id)->firstOrFail();

        // Scaled values drive the dashboard and the AI.
        $this->assertEqualsWithDelta(6.0, $row->litres, 0.001);
        $this->assertEqualsWithDelta(9.0, $row->flow_lpm, 0.001);

        // Raw values stay available for calibration.
        $this->assertSame(5880, (int) $row->pulses);
        $this->assertEqualsWithDelta(1.0, (float) $row->meta['raw_litres'], 0.001);
        $this->assertEqualsWithDelta(1.5, (float) $row->meta['raw_flow_lpm'], 0.001);
        $this->assertEqualsWithDelta(6.0, (float) $row->meta['sim_scale'], 0.001);
    }

    public function test_sim_scale_one_keeps_real_values(): void
    {
        $owner = User::create([
            'name' => 'Real Owner',
            'email' => 'real@example.test',
            'role' => 'houseowner',
            'password' => bcrypt('password'),
        ]);

        $unit = $owner->subUnitsOwned()->create([
            'name' => 'Real unit',
            'monthly_limit_litres' => 12000,
        ]);

        $device = $unit->devices()->create([
            'serial_number' => 'REAL-1',
            'name' => 'Real node',
            'token_hash' => hash('sha256', 'real-token'),
        ]);

        $this->withHeader('Authorization', 'Bearer real-token')->postJson('/api/v1/telemetry', [
            'readings' => [[
                'pulses' => 588,
                'litres' => 0.1,
                'flow_lpm' => 0.5,
                'relay_state' => false,
            ]],
        ])->assertOk();

        $row = Telemetry::where('device_id', $device->id)->firstOrFail();

        $this->assertEqualsWithDelta(0.1, $row->litres, 0.0001);
        $this->assertEqualsWithDelta(0.5, $row->flow_lpm, 0.001);
    }
}
