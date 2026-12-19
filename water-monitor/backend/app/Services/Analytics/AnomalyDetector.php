<?php

namespace App\Services\Analytics;

use App\Models\Alert;
use App\Models\Device;
use App\Models\PumpTest;

/**
 * Rule + statistics hybrid detector.
 *
 * The rules encode domain knowledge (continuous flow, night flow, relay/flow
 * contradiction). The statistical threshold (p95 of recent flow) adapts to the
 * calibrated pump/sensor setup instead of using a hard-coded litre value.
 */
class AnomalyDetector
{
    public function __construct(private readonly WaterAnalytics $analytics) {}

    /**
     * Evaluate one device and raise (or refresh) alerts.
     *
     * @return array<int, Alert>
     */
    public function evaluate(Device $device): array
    {
        $unit = $device->subUnit;
        $created = [];

        if (! $unit) {
            return $created;
        }

        $threshold = max(0.05, (float) $unit->leak_threshold_lpm);

        // During a timed demo the leak phase is only a few minutes long, so use
        // a one-minute window there instead of the production setting.
        $test = PumpTest::activeFor($device);
        $demo = $test !== null && $test->phase() === 'leak';
        $window = $demo ? 1 : max(5, (int) $unit->continuous_flow_minutes);

        // Offline check first: a dead node has no recent telemetry at all.
        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinutes(3))) {
            $created[] = $this->raise($device, 'device_offline', 'info', [
                'message' => 'No telemetry received for more than 3 minutes.',
                'cooldownMinutes' => 60,
            ]);
        }

        $recent = $device->telemetry()
            ->where('recorded_at', '>=', now()->subMinutes($window))
            ->orderBy('recorded_at')
            ->get(['flow_lpm', 'litres', 'relay_state', 'recorded_at']);

        if ($recent->isEmpty()) {
            $created = array_values(array_filter($created));

        if ($demo) {
            foreach ($created as $alert) {
                $alert->forceFill([
                    'message' => 'Test run: '.$alert->message,
                    'meta' => array_merge($alert->meta ?? [], ['demo' => true]),
                ])->save();
            }
        }

        return $created;
        }

        $flows = $recent->pluck('flow_lpm')->map(fn ($f) => (float) $f);
        $avgFlow = $flows->avg() ?? 0.0;
        $minFlow = $flows->min() ?? 0.0;
        $peakFlow = $flows->max() ?? 0.0;
        $litres = (float) $recent->sum('litres');

        // 1. Continuous flow above the leak threshold for the whole window.
        $leakRaised = false;

        if ($recent->count() >= 3 && $minFlow >= $threshold * 0.6 && $avgFlow >= $threshold) {
            $leakRaised = true;
            $created[] = $this->raise($device, 'continuous_leak', 'critical', [
                'peak_lpm' => $peakFlow,
                'estimated_litres' => $avgFlow * 60 * 24,
                'message' => sprintf(
                    'Continuous flow of %.2f L/min for %d minutes — possible leak or tap left running.',
                    $avgFlow,
                    $window
                ),
                'meta' => [
                    'window_minutes' => $window,
                    'avg_flow_lpm' => round($avgFlow, 3),
                    'min_flow_lpm' => round($minFlow, 3),
                    'threshold_lpm' => $threshold,
                ],
            ]);
        }

        // 2. Flow while the pump/valve is closed — bypass, siphon or wiring fault.
        if (! $leakRaised && ! $device->relay_state && $avgFlow >= $threshold) {
            $created[] = $this->raise($device, 'high_flow', 'critical', [
                'peak_lpm' => $peakFlow,
                'estimated_litres' => $avgFlow * 60 * 24,
                'message' => sprintf(
                    'Water is flowing (%.2f L/min) while the relay is OFF. Check for a leak or a stuck valve.',
                    $avgFlow
                ),
                'meta' => ['relay_state' => false, 'avg_flow_lpm' => round($avgFlow, 3)],
            ]);
        }

        // 3. Spike relative to the learned 95th percentile.
        $baseline = $this->analytics->flowBaseline($device);
        $p95 = $baseline['p95_lpm'];

        if ($p95 !== null && $peakFlow > max($p95 * 2.5, $threshold * 4)) {
            $created[] = $this->raise($device, 'high_flow', 'warning', [
                'peak_lpm' => $peakFlow,
                'estimated_litres' => $litres,
                'message' => sprintf(
                    'Flow spike of %.2f L/min (baseline p95 %.2f L/min).',
                    $peakFlow,
                    $p95
                ),
                'meta' => ['p95_lpm' => $p95, 'peak_lpm' => round($peakFlow, 3)],
            ]);
        }

        // 4. Relay ON but no water — dry run, air lock, or dead pump.
        if ($device->relay_state && $recent->count() >= 6 && $litres <= 0.001) {
            $created[] = $this->raise($device, 'sensor_fault', 'warning', [
                'message' => 'Pump is commanded ON but no pulses are arriving. Check priming, tubing or the sensor cable.',
                'meta' => ['relay_state' => true, 'litres' => $litres],
            ]);
        }

        // 5. Night-time flow (report §5.3.10 slow leak).
        $inNightWindow = $this->inWindow(now()->format('H:i:s'), (string) $unit->night_start, (string) $unit->night_end);

        if ($inNightWindow && $avgFlow >= $threshold) {
            $created[] = $this->raise($device, 'continuous_leak', 'warning', [
                'peak_lpm' => $peakFlow,
                'estimated_litres' => $avgFlow * 60 * 24,
                'message' => sprintf('Unusual %.2f L/min flow during the night window (%s–%s).', $avgFlow, $unit->night_start, $unit->night_end),
                'meta' => ['night_window' => true, 'avg_flow_lpm' => round($avgFlow, 3)],
            ]);
        }

        // 6. Budget thresholds.
        $created = array_merge($created, $this->evaluateBudget($device));

        $created = array_values(array_filter($created));

        if ($demo) {
            foreach ($created as $alert) {
                $alert->forceFill([
                    'message' => 'Test run: '.$alert->message,
                    'meta' => array_merge($alert->meta ?? [], ['demo' => true]),
                ])->save();
            }
        }

        return $created;
    }

    /**
     * @return array<int, Alert>
     */
    public function evaluateBudget(Device $device): array
    {
        $unit = $device->subUnit;
        $limit = (float) ($unit?->monthly_limit_litres ?? 0);

        if ($limit <= 0) {
            return [];
        }

        $mtd = $this->analytics->monthToDate($device);
        $percent = $mtd / $limit * 100;
        $out = [];

        if ($percent >= 100) {
            $out[] = $this->raise($device, 'budget_exceeded', 'critical', [
                'message' => sprintf('Monthly budget exhausted: %.1f L of %.1f L used.', $mtd, $limit),
                'cooldownMinutes' => 720,
                'meta' => ['percent_used' => round($percent, 1)],
            ]);
        } elseif ($percent >= (int) $unit->warning_percent) {
            $out[] = $this->raise($device, 'budget_warning', 'warning', [
                'message' => sprintf('%.1f%% of the monthly budget used (%.1f / %.1f L).', $percent, $mtd, $limit),
                'cooldownMinutes' => 720,
                'meta' => ['percent_used' => round($percent, 1)],
            ]);
        }

        return $out;
    }

    private function raise(Device $device, string $type, string $severity, array $data): ?Alert
    {
        $cooldown = (int) ($data['cooldownMinutes'] ?? 30);

        $exists = $device->alerts()
            ->where('type', $type)
            ->where('status', 'active')
            ->where('detected_at', '>=', now()->subMinutes($cooldown))
            ->exists();

        if ($exists) {
            return null;
        }

        $litres = isset($data['estimated_litres']) ? (float) $data['estimated_litres'] : null;

        $alert = $device->alerts()->create([
            'sub_unit_id' => $device->sub_unit_id,
            'type' => $type,
            'severity' => $severity,
            'detected_at' => now(),
            'peak_lpm' => $data['peak_lpm'] ?? null,
            'estimated_litres' => $litres,
            'estimated_cost' => $litres !== null
                ? round($litres / 1000 * (float) config('water.tariff_per_m3', 2.16), 2)
                : null,
            'status' => 'active',
            'message' => $data['message'] ?? $type,
            'meta' => $data['meta'] ?? null,
        ]);

        // The relay is manual-only. Detection raises an alert; it never turns the
        // pump off by itself, so nothing can surprise the user while they are away.

        return $alert;
    }

    private function inWindow(string $time, string $start, string $end): bool
    {
        if ($start <= $end) {
            return $time >= $start && $time <= $end;
        }

        return $time >= $start || $time <= $end;
    }
}
