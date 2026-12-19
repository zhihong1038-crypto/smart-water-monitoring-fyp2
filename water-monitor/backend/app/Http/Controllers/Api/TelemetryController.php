<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyRollup;
use App\Models\Device;
use App\Models\Telemetry;
use App\Models\PumpTest;
use App\Services\Analytics\AnomalyDetector;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TelemetryController extends Controller
{
    public function __construct(private readonly AnomalyDetector $detector) {}

    /**
     * Device ingest endpoint.
     * POST /api/v1/telemetry  (X-Device-Token / Bearer <device token>)
     */
    public function store(Request $request)
    {
        /** @var Device $device */
        $device = $request->attributes->get('device');

        $data = $request->validate([
            'firmware_version' => ['nullable', 'string', 'max:20'],
            'readings' => ['required', 'array', 'min:1', 'max:300'],
            'readings.*.recorded_at' => ['nullable', 'date'],
            'readings.*.pulses' => ['required', 'integer', 'min:0'],
            'readings.*.litres' => ['required', 'numeric', 'min:0'],
            'readings.*.flow_lpm' => ['required', 'numeric', 'min:0'],
            'readings.*.relay_state' => ['required', 'boolean'],
            'readings.*.rssi' => ['nullable', 'integer'],
            'readings.*.source' => ['nullable', 'in:device,simulator,mqtt'],
        ]);

        $now = now();

        // Bench-rig simulation scale: 1.0 for a real meter, e.g. 6.0 for a
        // 1.5 L/min pump that should read like a 9 L/min fixture. Pulses stay
        // raw; the raw litres/flow are kept in meta for calibration.
        $scale = max(0.1, (float) ($device->sim_scale ?: 1.0));
        $rows = [];

        foreach ($data['readings'] as $reading) {
            $recordedAt = isset($reading['recorded_at'])
                ? Carbon::parse($reading['recorded_at'])->setTimezone(config('app.timezone'))
                : $now->copy();

            $rawLitres = round((float) $reading['litres'], 4);
            $rawFlow = round((float) $reading['flow_lpm'], 3);

            $rows[] = [
                'device_id' => $device->id,
                'recorded_at' => $recordedAt->format('Y-m-d H:i:s'),
                'pulses' => (int) $reading['pulses'],
                'litres' => round($rawLitres * $scale, 4),
                'flow_lpm' => round($rawFlow * $scale, 3),
                'relay_state' => (bool) $reading['relay_state'],
                'rssi' => $reading['rssi'] ?? null,
                'source' => $reading['source'] ?? 'device',
                'meta' => json_encode([
                    'raw_litres' => $rawLitres,
                    'raw_flow_lpm' => $rawFlow,
                    'sim_scale' => $scale,
                ]),
                'created_at' => $now,
            ];
        }

        Telemetry::insert($rows);

        $last = end($rows);

        $device->forceFill([
            'last_seen_at' => $now,
            'is_online' => true,
            'relay_state' => (bool) $last['relay_state'],
            'firmware_version' => $data['firmware_version'] ?? $device->firmware_version,
        ])->save();

        $this->refreshTodayRollup($device);

        // Run the detector at most once every 20s per device.
        if (Cache::add('anomaly-check:'.$device->id, 1, 20)) {
            $this->detector->evaluate($device);
        }

        return response()->json([
            'ok' => true,
            'server_time' => $now->toIso8601String(),
            'accepted' => count($rows),
            'command' => [
                'relay' => (bool) $device->fresh()->desired_relay_state,
                'poll_after_seconds' => 10,
            ],
        ]);
    }

    /**
     * Heartbeat used by the MQTT bridge (and any device that only reports
     * presence). Updates last_seen without inventing a flow reading.
     * POST /api/v1/heartbeat
     */
    public function heartbeat(Request $request)
    {
        /** @var Device $device */
        $device = $request->attributes->get('device');

        $data = $request->validate([
            'relay_state' => ['nullable', 'boolean'],
            'online' => ['nullable', 'boolean'],
            'firmware_version' => ['nullable', 'string', 'max:20'],
        ]);

        $online = $data['online'] ?? true;
        $updates = ['is_online' => $online];

        if ($online) {
            $updates['last_seen_at'] = now();
        }

        if (array_key_exists('relay_state', $data) && $data['relay_state'] !== null) {
            $updates['relay_state'] = (bool) $data['relay_state'];
        }

        if (! empty($data['firmware_version'])) {
            $updates['firmware_version'] = $data['firmware_version'];
        }

        $device->forceFill($updates)->save();

        return response()->json([
            'ok' => true,
            'online' => $online,
            'relay' => (bool) $device->desired_relay_state,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * Firmware polls this between uploads.
     * GET /api/v1/device/command
     */
    public function command(Request $request)
    {
        /** @var Device $device */
        $device = $request->attributes->get('device');

        // A running leak demo owns the relay: ON during the normal phase, OFF
        // during the leak phase. Afterwards normal manual control resumes.
        $test = PumpTest::activeFor($device);
        $relay = $test?->relayCommand() ?? (bool) $device->desired_relay_state;

        return response()->json([
            'serial_number' => $device->serial_number,
            'relay' => $relay,
            'test' => $test?->state(),
            'reported_relay' => (bool) $device->relay_state,
            'pulses_per_litre' => $device->pulses_per_litre,
            'sim_scale' => (float) $device->sim_scale,
            'poll_after_seconds' => 10,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    private function refreshTodayRollup(Device $device): void
    {
        $start = now()->startOfDay();

        $agg = DB::table('telemetry')
            ->where('device_id', $device->id)
            ->where('recorded_at', '>=', $start->format('Y-m-d H:i:s'))
            ->selectRaw('SUM(litres) as total_litres, MAX(flow_lpm) as peak_lpm, COUNT(*) as samples')
            ->first();

        $activeSamples = DB::table('telemetry')
            ->where('device_id', $device->id)
            ->where('recorded_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('flow_lpm', '>', 0)
            ->count();

        $threshold = (float) ($device->subUnit?->leak_threshold_lpm ?? 0.3);

        $leakLitres = (float) DB::table('telemetry')
            ->where('device_id', $device->id)
            ->where('recorded_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('flow_lpm', '>=', $threshold)
            ->sum('litres');

        $samples = (int) ($agg->samples ?? 0);

        DailyRollup::updateOrCreate(
            ['device_id' => $device->id, 'date' => now()->toDateString()],
            [
                'total_litres' => round((float) ($agg->total_litres ?? 0), 3),
                'peak_lpm' => round((float) ($agg->peak_lpm ?? 0), 3),
                'samples' => $samples,
                'active_minutes' => (int) round($activeSamples * 5 / 60),
                'leak_litres' => round($leakLitres, 3),
            ]
        );
    }
}
