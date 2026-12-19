<?php

namespace Database\Seeders;

use App\Models\Alert;
use App\Models\DailyRollup;
use App\Models\Device;
use App\Models\SubUnit;
use App\Models\Telemetry;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /** Demo device tokens (plaintext). In production, tokens are shown once at pairing. */
    public const DEMO_TOKENS = [
        'WTR-ESP32-0001' => 'wtr_demo_device_0001',
        'WTR-ESP32-0002' => 'wtr_demo_device_0002',
        'WTR-ESP32-0003' => 'wtr_demo_device_0003',
    ];

    public function run(): void
    {
        mt_srand(20261023);

        $owner = User::create([
            'name' => 'Aiman Hakim',
            'email' => 'owner@water.test',
            'phone' => '+60 12-345 6789',
            'role' => 'houseowner',
            'password' => Hash::make('password'),
        ]);

        $resident = User::create([
            'name' => 'Nurul Izzah',
            'email' => 'resident@water.test',
            'phone' => '+60 13-222 3344',
            'role' => 'resident',
            'houseowner_id' => $owner->id,
            'password' => Hash::make('password'),
        ]);

        User::create([
            'name' => 'Kumar Raj',
            'email' => 'tenant2@water.test',
            'role' => 'resident',
            'houseowner_id' => $owner->id,
            'password' => Hash::make('password'),
        ]);

        $units = [
            ['name' => 'A-01-01', 'code' => 'A101', 'location' => 'Block A, Level 1', 'limit' => 12000, 'resident' => $resident->id, 'device' => 'WTR-ESP32-0001', 'leak' => true],
            ['name' => 'A-01-02', 'code' => 'A102', 'location' => 'Block A, Level 1', 'limit' => 9000, 'resident' => null, 'device' => 'WTR-ESP32-0002', 'leak' => false],
            ['name' => 'B-02-01', 'code' => 'B201', 'location' => 'Block B, Level 2', 'limit' => 15000, 'resident' => null, 'device' => 'WTR-ESP32-0003', 'leak' => false],
        ];

        foreach ($units as $index => $config) {
            $unit = SubUnit::create([
                'houseowner_id' => $owner->id,
                'resident_id' => $config['resident'],
                'name' => $config['name'],
                'code' => $config['code'],
                'location' => $config['location'],
                'monthly_limit_litres' => $config['limit'],
                'warning_percent' => 75,
                'ai_enabled' => true,
                'auto_shutoff_enabled' => false,
                'leak_threshold_lpm' => 0.30,
                'continuous_flow_minutes' => 15,
                'night_start' => '00:00:00',
                'night_end' => '05:00:00',
            ]);

            $device = Device::create([
                'sub_unit_id' => $unit->id,
                'serial_number' => $config['device'],
                'name' => 'ESP32 Flow Node '.($index + 1),
                'token_hash' => hash('sha256', self::DEMO_TOKENS[$config['device']]),
                'firmware_version' => '1.0.0',
                'pulses_per_litre' => 5880,
                'sim_scale' => 1.0, // demo history is already full-scale
                'is_online' => $index !== 2,
                'last_seen_at' => $index === 2 ? now()->subHours(2) : now()->subSeconds(5),
                'relay_state' => false,
                'desired_relay_state' => false,
            ]);

            $this->seedHistory($device, $index === 0);
            $this->seedTelemetry($device, $index, $config['leak']);
        }

        Alert::create([
            'device_id' => Device::where('serial_number', 'WTR-ESP32-0001')->value('id'),
            'sub_unit_id' => SubUnit::where('code', 'A101')->value('id'),
            'type' => 'continuous_leak',
            'severity' => 'critical',
            'detected_at' => now()->subMinutes(12),
            'peak_lpm' => 0.62,
            'estimated_litres' => 864,
            'estimated_cost' => 1.87,
            'status' => 'active',
            'message' => 'Continuous 0.45 L/min flow with the relay OFF — possible leak on the outlet line.',
            'meta' => ['auto_shutoff' => true, 'source' => 'seed'],
        ]);

        Alert::create([
            'device_id' => Device::where('serial_number', 'WTR-ESP32-0002')->value('id'),
            'sub_unit_id' => SubUnit::where('code', 'A102')->value('id'),
            'type' => 'budget_warning',
            'severity' => 'warning',
            'detected_at' => now()->subHours(6),
            'status' => 'active',
            'message' => '78.4% of the monthly budget already used.',
            'meta' => ['percent_used' => 78.4],
        ]);
    }

    private function seedHistory(Device $device, bool $leaky): void
    {
        $rows = [];
        $base = $leaky ? 240 : ($device->sub_unit_id % 2 === 0 ? 180 : 150);

        for ($daysAgo = 75; $daysAgo >= 0; $daysAgo--) {
            $date = now()->subDays($daysAgo);

            $weekend = in_array($date->dayOfWeek, [0, 6], true) ? 1.28 : 1.0;
            $noise = 0.85 + (mt_rand(0, 300) / 1000);
            $trend = 1 + ((75 - $daysAgo) / 75) * 0.12;

            $litres = $base * $weekend * $noise * $trend;

            if ($leaky && $daysAgo <= 9) {
                $litres += 55;
            }

            $rows[] = [
                'device_id' => $device->id,
                'date' => $date->toDateString(),
                'total_litres' => round($litres, 3),
                'peak_lpm' => round(4.5 + mt_rand(0, 450) / 100, 3),
                'active_minutes' => mt_rand(35, 110),
                'leak_litres' => $leaky && $daysAgo <= 9 ? round(55, 3) : 0,
                'samples' => mt_rand(8000, 12000),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DailyRollup::insert($rows);
    }

    /**
     * 4 hours of 5-second readings with realistic events.
     */
    private function seedTelemetry(Device $device, int $index, bool $leaky): void
    {
        if ($index === 2) {
            return; // offline unit, no recent telemetry
        }

        $interval = 5;
        $points = 4 * 60 * 60 / $interval; // 2880
        $rows = [];
        $now = now();
        $pulsesPerLitre = 5880;

        // Define events as [start offset seconds ago, duration seconds, flow lpm]
        $events = [
            [3 * 3600 + 1200, 500, 7.5],  // shower
            [2 * 3600 + 600, 190, 6.4],   // tap
            [1 * 3600 + 1800, 95, 9.0],   // kitchen tap
            [50 * 60, 240, 6.8],          // short tap
        ];

        for ($i = $points; $i >= 0; $i--) {
            $secondsAgo = $i * $interval;
            $recordedAt = $now->copy()->subSeconds($secondsAgo);

            $flow = 0.0;

            foreach ($events as [$startAgo, $duration, $rate]) {
                if ($secondsAgo <= $startAgo && $secondsAgo > $startAgo - $duration) {
                    $flow = $rate;
                }
            }

            // Slow leak on unit 1: continuous 0.45 L/min for the last 45 minutes.
            if ($leaky && $secondsAgo <= 45 * 60) {
                $flow = max($flow, 0.45);
            }

            $litres = $flow * $interval / 60;

            $rows[] = [
                'device_id' => $device->id,
                'recorded_at' => $recordedAt->format('Y-m-d H:i:s'),
                'pulses' => (int) round($litres * $pulsesPerLitre),
                'litres' => round($litres, 4),
                'flow_lpm' => round($flow, 3),
                'relay_state' => $flow > 0 && ! ($leaky && $secondsAgo <= 45 * 60),
                'rssi' => -55 - mt_rand(0, 12),
                'source' => 'simulator',
                'created_at' => now(),
            ];

            if (count($rows) === 500) {
                Telemetry::insert($rows);
                $rows = [];
            }
        }

        if ($rows) {
            Telemetry::insert($rows);
        }
    }
}
