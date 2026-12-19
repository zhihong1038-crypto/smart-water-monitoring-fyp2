<?php

namespace App\Services\Ai;

use App\Models\AiInsight;
use App\Models\Device;
use App\Models\SubUnit;
use App\Services\Analytics\WaterAnalytics;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turns measured water data into a diagnosis.
 *
 * Division of labour:
 *   - WaterAnalytics computes forecast, averages, trends (deterministic).
 *   - DeepSeek explains them, ranks risk and writes actions (language layer).
 *   - If the API is down or unkeyed, a deterministic fallback produces a
 *     usable diagnosis so the UI never breaks.
 */
class WaterAnalyst
{
    public function __construct(
        private readonly WaterAnalytics $analytics,
        private readonly DeepSeekClient $client,
    ) {}

    public function analyze(SubUnit $unit): array
    {
        $device = $this->primaryDevice($unit);

        if (! $device) {
            return $this->result('rules', [
                'headline' => 'No sensor paired yet',
                'risk_level' => 'low',
                'forecast_comment' => 'Pair an ESP32 node to start collecting telemetry.',
                'anomalies' => [],
                'recommendations' => ['Open Device Management and pair a node using its serial number.'],
                'estimated_waste_rm' => 0,
                'confidence' => 0,
            ], null, null);
        }

        $context = $this->buildContext($unit, $device);
        $fallback = $this->ruleBasedDiagnosis($context);

        if (! $this->client->enabled() || ! $unit->ai_enabled) {
            return $this->persist($unit, $device, 'rules', $fallback, null);
        }

        try {
            $response = $this->client->chatJson([
                ['role' => 'system', 'content' => $this->systemPrompt()],
                ['role' => 'user', 'content' => json_encode($context, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)],
            ]);

            $payload = $this->normalise($response['json'], $fallback);

            return $this->persist($unit, $device, 'deepseek', $payload, $response);
        } catch (Throwable $e) {
            Log::warning('AI analysis fell back to rules', ['error' => $e->getMessage()]);

            $fallback['headline'] = $fallback['headline'].' (AI offline, rule-based result)';

            return $this->persist($unit, $device, 'rules', $fallback, null);
        }
    }

    public function buildContext(SubUnit $unit, ?Device $device = null): array
    {
        $device ??= $this->primaryDevice($unit);
        $summary = $device ? $this->analytics->summary($device) : null;
        $forecast = $device ? $this->analytics->forecast($device) : null;
        $series = $device ? $this->analytics->dailySeries($device, 14) : [];
        $baseline = $device ? $this->analytics->flowBaseline($device) : null;

        $alerts = $unit->alerts()
            ->whereIn('status', ['active', 'acknowledged'])
            ->latest('detected_at')
            ->limit(5)
            ->get()
            ->map(fn ($a) => [
                'type' => $a->type,
                'severity' => $a->severity,
                'status' => $a->status,
                'detected_at' => $a->detected_at?->toIso8601String(),
                'message' => $a->message,
                'estimated_litres' => $a->estimated_litres,
            ])
            ->all();

        return [
            'generated_at' => now()->toIso8601String(),
            'unit' => [
                'name' => $unit->name,
                'monthly_limit_litres' => (float) $unit->monthly_limit_litres,
                'warning_percent' => (int) $unit->warning_percent,
                'leak_threshold_lpm' => (float) $unit->leak_threshold_lpm,
                'night_window' => [$unit->night_start, $unit->night_end],
            ],
            'billing_period' => [
                'day_of_month' => now()->day,
                'days_in_month' => now()->daysInMonth,
                'days_remaining' => max(0, now()->daysInMonth - now()->day),
            ],
            'current' => [
                'flow_lpm' => $summary['current_flow_lpm'] ?? 0,
                'device_online' => $summary['is_online'] ?? false,
                'relay_on' => $summary['relay_state'] ?? false,
                'last_reading_age_seconds' => $summary['last_reading']['age_seconds'] ?? null,
            ],
            'forecast' => $forecast,
            'baseline' => $baseline,
            'daily_totals_litres' => array_map(
                fn ($row) => ['date' => $row['date'], 'litres' => $row['litres']],
                $series
            ),
            'recent_alerts' => $alerts,
            'tariff_rm_per_m3' => (float) config('water.tariff_per_m3', 2.16),
        ];
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
You are the analytics engine of an IoT water monitoring system used by landlords and
residents in Malaysia. You receive a JSON snapshot of measured data from one sub-unit.

Rules:
- Use ONLY the numbers in the JSON. Never invent readings, dates or devices.
- All volumes are litres, flow is litres per minute, money is Malaysian Ringgit (RM).
- Be concrete and quantitative: cite the number that drives each conclusion.
- If the snapshot is too sparse (fewer than 3 days of data), say so and set confidence low.
- Risk levels: low, medium, high, critical.

Return ONE JSON object with exactly these keys:
{
  "headline": "<= 16 words, plain language",
  "risk_level": "low|medium|high|critical",
  "forecast_comment": "<= 45 words explaining the month-end projection vs the limit",
  "anomalies": [{"title": "...", "evidence": "...", "action": "..."}],
  "recommendations": ["<= 4 short imperative actions"],
  "estimated_waste_rm": 0.0,
  "confidence": 0.0
}
No markdown, no text outside the JSON.
PROMPT;
    }

    /**
     * Fill gaps so the UI can always render a complete card.
     */
    private function normalise(array $json, array $fallback): array
    {
        $risk = strtolower((string) ($json['risk_level'] ?? $fallback['risk_level']));
        $risk = in_array($risk, ['low', 'medium', 'high', 'critical'], true) ? $risk : $fallback['risk_level'];

        $anomalies = [];

        foreach ((array) ($json['anomalies'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $anomalies[] = [
                'title' => (string) ($item['title'] ?? 'Anomaly'),
                'evidence' => (string) ($item['evidence'] ?? ''),
                'action' => (string) ($item['action'] ?? ''),
            ];
        }

        return [
            'headline' => (string) ($json['headline'] ?? $fallback['headline']),
            'risk_level' => $risk,
            'forecast_comment' => (string) ($json['forecast_comment'] ?? $fallback['forecast_comment']),
            'anomalies' => $anomalies ?: $fallback['anomalies'],
            'recommendations' => array_values(array_filter(array_map(
                'strval',
                (array) ($json['recommendations'] ?? $fallback['recommendations'])
            ))),
            'estimated_waste_rm' => round((float) ($json['estimated_waste_rm'] ?? $fallback['estimated_waste_rm']), 2),
            'confidence' => max(0, min(1, (float) ($json['confidence'] ?? $fallback['confidence']))),
        ];
    }

    private function ruleBasedDiagnosis(array $ctx): array
    {
        $f = $ctx['forecast'] ?? [];
        $percent = (float) ($f['percent_used'] ?? 0);
        $projected = (float) ($f['projected_percent'] ?? 0);
        $daysLeft = (int) ($ctx['billing_period']['days_remaining'] ?? 0);
        $limit = (float) ($ctx['unit']['monthly_limit_litres'] ?? 0);
        $mtd = (float) ($f['month_to_date_litres'] ?? 0);
        $daily = (float) ($f['projected_daily_average'] ?? 0);

        $risk = match (true) {
            $percent >= 100 => 'critical',
            $projected >= 100 => 'high',
            $percent >= 75 => 'medium',
            default => 'low',
        };

        $activeAlerts = collect($ctx['recent_alerts'])->where('status', 'active');
        $criticalAlert = $activeAlerts->firstWhere('severity', 'critical');

        if ($criticalAlert) {
            $risk = 'critical';
        }

        $anomalies = [];

        foreach ($activeAlerts as $alert) {
            $anomalies[] = [
                'title' => ucwords(str_replace('_', ' ', (string) $alert['type'])),
                'evidence' => (string) $alert['message'],
                'action' => 'Acknowledge after checking the sensor and the plumbing at this unit.',
            ];
        }

        $waste = 0.0;

        foreach ($ctx['recent_alerts'] as $alert) {
            if (! empty($alert['estimated_litres'])) {
                $waste += (float) $alert['estimated_litres'] / 1000 * (float) $ctx['tariff_rm_per_m3'];
            }
        }

        $recommendations = [];

        if ($criticalAlert) {
            $recommendations[] = 'Inspect the outlet line and close the isolation valve until the leak is fixed.';
        }

        if ($projected >= 100) {
            $recommendations[] = sprintf('Reduce daily use below %.0f L to stay inside the %.0f L budget.', $limit / max(1, now()->daysInMonth), $limit);
        }

        if ($percent >= (int) ($ctx['unit']['warning_percent'] ?? 75)) {
            $recommendations[] = 'Check for a running toilet, dripping tap or hose leak.';
        }

        if (! ($ctx['current']['device_online'] ?? true)) {
            $recommendations[] = 'Sensor is offline — verify Wi-Fi and the 5V supply at the node.';
        }

        if (empty($recommendations)) {
            $recommendations[] = 'Usage is within budget; no action needed this week.';
        }

        return [
            'headline' => $criticalAlert
                ? sprintf('Abnormal flow detected: %s', str_replace('_', ' ', (string) $criticalAlert['type']))
                : sprintf(
                    '%s: %d%% of budget used with %d days left',
                    $risk === 'low' ? 'On track' : 'Attention',
                    (int) round($percent),
                    $daysLeft
                ),
            'risk_level' => $risk,
            'forecast_comment' => sprintf(
                'At ~%.0f L/day the month is projected to end at %.0f L (%.0f%% of the %.0f L limit).',
                $daily,
                $mtd + $daily * $daysLeft,
                $projected,
                $limit
            ),
            'anomalies' => $anomalies,
            'recommendations' => array_slice($recommendations, 0, 4),
            'estimated_waste_rm' => round($waste, 2),
            'confidence' => min(0.9, 0.3 + 0.05 * (int) ($f['days_observed'] ?? 0)),
        ];
    }

    private function persist(SubUnit $unit, ?Device $device, string $source, array $payload, ?array $response): array
    {
        $insight = AiInsight::create([
            'sub_unit_id' => $unit->id,
            'device_id' => $device?->id,
            'kind' => 'diagnosis',
            'model' => $response['model'] ?? null,
            'prompt_tokens' => $response['prompt_tokens'] ?? 0,
            'completion_tokens' => $response['completion_tokens'] ?? 0,
            'payload' => $payload,
            'content' => json_encode($payload, JSON_UNESCAPED_SLASHES),
            'created_at' => now(),
        ]);

        return $this->result($source, $payload, $insight->id, $response['model'] ?? null);
    }

    private function result(string $source, array $payload, ?int $insightId, ?string $model): array
    {
        return [
            'source' => $source,
            'model' => $model,
            'insight_id' => $insightId,
            'payload' => $payload,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    public function primaryDevice(SubUnit $unit): ?Device
    {
        return $unit->devices()->orderByDesc('last_seen_at')->first()
            ?? $unit->devices()->first();
    }
}
