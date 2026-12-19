<?php

namespace App\Services\Analytics;

use App\Models\Device;
use App\Models\SubUnit;
use Illuminate\Support\Carbon;

/**
 * Deterministic analytics.
 *
 * Everything in this class is plain arithmetic so the dashboard and the AI
 * prompts share one source of truth. DeepSeek never computes the numbers; it
 * only explains them (see App\Services\Ai\WaterAnalyst).
 */
class WaterAnalytics
{
    public function monthToDate(Device $device): float
    {
        $start = now()->startOfMonth();
        $today = now()->startOfDay();

        $rolled = (float) $device->rollups()
            ->where('date', '>=', $start->toDateString())
            ->where('date', '<', $today->toDateString())
            ->sum('total_litres');

        $live = (float) $device->telemetry()
            ->where('recorded_at', '>=', $today)
            ->sum('litres');

        return round($rolled + $live, 3);
    }

    public function today(Device $device): float
    {
        return round((float) $device->telemetry()
            ->where('recorded_at', '>=', now()->startOfDay())
            ->sum('litres'), 3);
    }

    public function lastReading(Device $device): ?array
    {
        $row = $device->telemetry()->orderByDesc('recorded_at')->first();

        if (! $row) {
            return null;
        }

        return [
            'flow_lpm' => (float) $row->flow_lpm,
            'litres' => (float) $row->litres,
            'relay_state' => (bool) $row->relay_state,
            'recorded_at' => $row->recorded_at?->toIso8601String(),
            'age_seconds' => $row->recorded_at?->diffInSeconds(now()),
        ];
    }

    /**
     * @return array<int, array{date: string, litres: float, peak_lpm: float}>
     */
    public function dailySeries(Device $device, int $days = 30): array
    {
        $rows = $device->rollups()
            ->where('date', '>=', now()->subDays($days - 1)->toDateString())
            ->orderBy('date')
            ->get()
            ->keyBy(fn ($r) => $r->date->toDateString());

        $series = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $row = $rows->get($date);

            $series[] = [
                'date' => $date,
                'litres' => round((float) ($row->total_litres ?? 0), 2),
                'peak_lpm' => round((float) ($row->peak_lpm ?? 0), 2),
                'leak_litres' => round((float) ($row->leak_litres ?? 0), 2),
            ];
        }

        return $series;
    }

    /**
     * Weighted moving average + ordinary-least-squares trend.
     * This is the "predictive moving average" named in the report (§2.5.3).
     */
    public function forecast(Device $device): array
    {
        $unit = $device->subUnit;
        $limit = (float) ($unit?->monthly_limit_litres ?? 0);
        $mtd = $this->monthToDate($device);
        $series = $this->dailySeries($device, 31);

        // Drop today: it is a partial day and would bias the average downwards
        // early in the day. Forecast only from complete days.
        array_pop($series);

        $values = array_map(fn ($r) => (float) $r['litres'], $series);

        $wma = $this->weightedMean($values, 14);
        $slope = $this->slope($values, 7);

        // Project forward using the recent level plus half of the weekly trend.
        $projectedDaily = max(0.0, $wma + ($slope * 3.5));

        $daysInMonth = now()->daysInMonth;
        $remaining = max(0, $daysInMonth - now()->day);
        $projectedMonthEnd = $mtd + ($projectedDaily * $remaining);

        $activeDays = count(array_filter($values, fn ($v) => $v > 0.01));
        $confidence = $activeDays >= 14 ? 'high' : ($activeDays >= 7 ? 'medium' : 'low');

        $percentUsed = $limit > 0 ? ($mtd / $limit) * 100 : 0.0;
        $projectedPercent = $limit > 0 ? ($projectedMonthEnd / $limit) * 100 : 0.0;
        $daysToLimit = ($limit > 0 && $projectedDaily > 0)
            ? max(0.0, ($limit - $mtd) / $projectedDaily)
            : null;

        return [
            'month_to_date_litres' => round($mtd, 2),
            'daily_average_7d' => round($this->mean(array_slice($values, -7)), 2),
            'daily_average_30d' => round($this->mean($values), 2),
            'weighted_daily_average' => round($wma, 2),
            'trend_litres_per_day' => round($slope, 2),
            'projected_daily_average' => round($projectedDaily, 2),
            'projected_month_end_litres' => round($projectedMonthEnd, 2),
            'monthly_limit_litres' => round($limit, 2),
            'percent_used' => round($percentUsed, 1),
            'projected_percent' => round($projectedPercent, 1),
            'days_to_limit' => $daysToLimit === null ? null : round($daysToLimit, 1),
            'will_exceed' => $limit > 0 && $projectedMonthEnd > $limit,
            'confidence' => $confidence,
            'days_observed' => $activeDays,
        ];
    }

    /**
     * Live summary used by dashboards and API responses.
     */
    public function summary(Device $device): array
    {
        $last = $this->lastReading($device);
        $forecast = $this->forecast($device);

        return [
            'device_id' => $device->id,
            'serial_number' => $device->serial_number,
            'name' => $device->name,
            'is_online' => $device->isOnline(),
            'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            'relay_state' => (bool) $device->relay_state,
            'desired_relay_state' => (bool) $device->desired_relay_state,
            'sim_scale' => (float) $device->sim_scale,
            'current_flow_lpm' => $last['flow_lpm'] ?? 0.0,
            'today_litres' => $this->today($device),
            'forecast' => $forecast,
            'last_reading' => $last,
            'active_alerts' => $device->alerts()->active()->count(),
        ];
    }

    /**
     * 24h of 5-minute buckets for the live chart.
     *
     * @return array<int, array{t: string, litres: float, flow_lpm: float}>
     */
    public function recentBuckets(Device $device, int $hours = 24, int $bucketMinutes = 5): array
    {
        $rows = $device->telemetry()
            ->where('recorded_at', '>=', now()->subHours($hours))
            ->orderBy('recorded_at')
            ->get(['recorded_at', 'litres', 'flow_lpm']);

        $buckets = [];

        foreach ($rows as $row) {
            $ts = Carbon::parse($row->recorded_at)->startOfMinute();
            $ts->setTime((int) $ts->hour, intdiv((int) $ts->minute, $bucketMinutes) * $bucketMinutes, 0);
            $key = $ts->toIso8601String();

            $buckets[$key] ??= ['t' => $key, 'litres' => 0.0, 'flow_lpm' => 0.0, 'n' => 0];
            $buckets[$key]['litres'] += (float) $row->litres;
            $buckets[$key]['flow_lpm'] += (float) $row->flow_lpm;
            $buckets[$key]['n']++;
        }

        return array_values(array_map(function ($b) {
            return [
                't' => $b['t'],
                'litres' => round($b['litres'], 3),
                'flow_lpm' => $b['n'] ? round($b['flow_lpm'] / $b['n'], 2) : 0.0,
            ];
        }, $buckets));
    }

    /**
     * 95th percentile of flow over the baseline window.
     */
    public function flowBaseline(Device $device, int $days = 7): array
    {
        $query = $device->telemetry()->where('recorded_at', '>=', now()->subDays($days));
        $count = (clone $query)->count();

        if ($count < 20) {
            return ['samples' => $count, 'p95_lpm' => null, 'max_lpm' => null];
        }

        $p95 = (clone $query)
            ->orderByDesc('flow_lpm')
            ->skip((int) floor($count * 0.05))
            ->value('flow_lpm');

        return [
            'samples' => $count,
            'p95_lpm' => round((float) $p95, 3),
            'max_lpm' => round((float) (clone $query)->max('flow_lpm'), 3),
        ];
    }

    public function unitSummary(SubUnit $unit): array
    {
        $devices = $unit->devices()->get();

        $today = 0.0;
        $mtd = 0.0;
        $flow = 0.0;
        $online = false;

        foreach ($devices as $device) {
            $today += $this->today($device);
            $mtd += $this->monthToDate($device);
            $last = $this->lastReading($device);
            $flow += $last['flow_lpm'] ?? 0;
            $online = $online || $device->isOnline();
        }

        $limit = (float) $unit->monthly_limit_litres;
        $tariff = (float) config('water.tariff_per_m3', 2.16);

        return [
            'unit_id' => $unit->id,
            'name' => $unit->name,
            'code' => $unit->code,
            'today_litres' => round($today, 2),
            'month_to_date_litres' => round($mtd, 2),
            'monthly_limit_litres' => round($limit, 2),
            'percent_used' => $limit > 0 ? round($mtd / $limit * 100, 1) : 0.0,
            'current_flow_lpm' => round($flow, 2),
            'is_online' => $online,
            'active_alerts' => $unit->alerts()->active()->count(),
            'devices' => $devices->count(),
            'estimated_cost_rm' => round($mtd / 1000 * $tariff, 2),
            'resident' => $unit->resident?->name,
            'warning_percent' => (int) $unit->warning_percent,
            'leak_threshold_lpm' => (float) $unit->leak_threshold_lpm,
            'continuous_flow_minutes' => (int) $unit->continuous_flow_minutes,
            'night_start' => (string) $unit->night_start,
            'night_end' => (string) $unit->night_end,
            'ai_enabled' => (bool) $unit->ai_enabled,
            'auto_shutoff_enabled' => (bool) $unit->auto_shutoff_enabled,
        ];
    }

    private function weightedMean(array $values, int $window): float
    {
        $slice = array_slice($values, -$window);
        $slice = array_map(fn ($v) => max(0.0, (float) $v), $slice);

        if (empty($slice)) {
            return 0.0;
        }

        $weight = 1;
        $sum = 0.0;
        $weightSum = 0;

        foreach ($slice as $value) {
            $sum += $value * $weight;
            $weightSum += $weight;
            $weight++;
        }

        return $weightSum > 0 ? $sum / $weightSum : 0.0;
    }

    private function slope(array $values, int $window): float
    {
        $slice = array_slice($values, -$window);
        $n = count($slice);

        if ($n < 2) {
            return 0.0;
        }

        $sumX = 0;
        $sumY = 0.0;
        $sumXY = 0.0;
        $sumXX = 0.0;

        foreach ($slice as $x => $y) {
            $sumX += $x;
            $sumY += (float) $y;
            $sumXY += $x * (float) $y;
            $sumXX += $x * $x;
        }

        $denominator = ($n * $sumXX) - ($sumX * $sumX);

        return $denominator == 0 ? 0.0 : (($n * $sumXY) - ($sumX * $sumY)) / $denominator;
    }

    private function mean(array $values): float
    {
        return empty($values) ? 0.0 : array_sum($values) / count($values);
    }
}
