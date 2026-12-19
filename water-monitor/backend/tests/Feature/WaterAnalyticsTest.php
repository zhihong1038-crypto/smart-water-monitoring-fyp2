<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\DailyRollup;
use App\Models\Device;
use App\Models\SubUnit;
use App\Models\Telemetry;
use App\Models\User;
use App\Services\Analytics\AnomalyDetector;
use App\Services\Analytics\WaterAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaterAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private SubUnit $unit;

    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Test Owner',
            'email' => 'owner@example.test',
            'role' => 'houseowner',
            'password' => bcrypt('password'),
        ]);

        $this->unit = $this->owner->subUnitsOwned()->create([
            'name' => 'T-01-01',
            'monthly_limit_litres' => 6000,
            'warning_percent' => 75,
            'leak_threshold_lpm' => 0.3,
            'continuous_flow_minutes' => 5,
            'night_start' => '00:00:00',
            'night_end' => '00:00:00',
        ]);

        $this->device = $this->unit->devices()->create([
            'serial_number' => 'TEST-0001',
            'name' => 'Test node',
            'token_hash' => hash('sha256', 'test-token'),
        ]);
    }

    public function test_forecast_projects_constant_usage_to_month_end(): void
    {
        // 14 full days at 200 L/day, then 50 L of live telemetry today.
        for ($i = 14; $i >= 1; $i--) {
            DailyRollup::create([
                'device_id' => $this->device->id,
                'date' => now()->subDays($i)->toDateString(),
                'total_litres' => 200,
                'peak_lpm' => 5,
                'samples' => 100,
            ]);
        }

        Telemetry::create([
            'device_id' => $this->device->id,
            'recorded_at' => now(),
            'pulses' => 1000,
            'litres' => 50,
            'flow_lpm' => 5,
            'relay_state' => true,
        ]);

        // Today's rollup is refreshed on every ingest; mirror that here so the
        // 14-day window is a clean constant-200 series.
        DailyRollup::create([
            'device_id' => $this->device->id,
            'date' => now()->toDateString(),
            'total_litres' => 50,
            'peak_lpm' => 5,
            'samples' => 10,
        ]);

        $analytics = app(WaterAnalytics::class);
        $forecast = $analytics->forecast($this->device);

        // Constant history => WMA == 200, slope == 0.
        $this->assertEqualsWithDelta(200, $forecast['weighted_daily_average'], 0.01);
        $this->assertEqualsWithDelta(0, $forecast['trend_litres_per_day'], 0.01);
        $this->assertEqualsWithDelta(200, $forecast['projected_daily_average'], 0.01);

        $mtd = $analytics->monthToDate($this->device);
        $remaining = max(0, now()->daysInMonth - now()->day);

        $this->assertEqualsWithDelta(
            $mtd + 200 * $remaining,
            $forecast['projected_month_end_litres'],
            0.5
        );

        $this->assertEqualsWithDelta($mtd, $forecast['month_to_date_litres'], 0.01);
        $this->assertSame('high', $forecast['confidence']);
    }

    public function test_unit_summary_aggregates_devices(): void
    {
        Telemetry::create([
            'device_id' => $this->device->id,
            'recorded_at' => now(),
            'pulses' => 588,
            'litres' => 10,
            'flow_lpm' => 2,
            'relay_state' => true,
        ]);

        $summary = app(WaterAnalytics::class)->unitSummary($this->unit);

        $this->assertEqualsWithDelta(10, $summary['today_litres'], 0.01);
        $this->assertEqualsWithDelta(2, $summary['current_flow_lpm'], 0.01);
    }

    public function test_continuous_flow_raises_critical_leak_without_touching_the_relay(): void
    {
        $this->unit->update(['auto_shutoff_enabled' => true]);

        for ($i = 0; $i < 10; $i++) {
            Telemetry::create([
                'device_id' => $this->device->id,
                'recorded_at' => now()->subSeconds(300 - $i * 25),
                'pulses' => 48,
                'litres' => 0.008,
                'flow_lpm' => 0.45,
                'relay_state' => false,
            ]);
        }

        $this->device->forceFill([
            'last_seen_at' => now(),
            'relay_state' => false,
            'desired_relay_state' => true,
        ])->save();

        app(AnomalyDetector::class)->evaluate($this->device);

        $this->assertDatabaseHas('alerts', [
            'device_id' => $this->device->id,
            'type' => 'continuous_leak',
            'severity' => 'critical',
        ]);

        // Manual-only: an alert must never move the relay, even when the unit
        // still has auto_shutoff_enabled = true from older data.
        $this->assertTrue($this->device->fresh()->desired_relay_state);
    }

    public function test_detector_does_not_duplicate_alerts_during_cooldown(): void
    {
        for ($i = 0; $i < 10; $i++) {
            Telemetry::create([
                'device_id' => $this->device->id,
                'recorded_at' => now()->subSeconds(300 - $i * 25),
                'pulses' => 48,
                'litres' => 0.008,
                'flow_lpm' => 0.45,
                'relay_state' => false,
            ]);
        }

        $this->device->forceFill(['last_seen_at' => now(), 'relay_state' => false])->save();

        $detector = app(AnomalyDetector::class);
        $detector->evaluate($this->device);
        $detector->evaluate($this->device);

        $this->assertSame(
            1,
            Alert::where('device_id', $this->device->id)
                ->where('type', 'continuous_leak')
                ->count()
        );
    }

    public function test_relay_on_with_no_flow_flags_sensor_fault(): void
    {
        for ($i = 0; $i < 10; $i++) {
            Telemetry::create([
                'device_id' => $this->device->id,
                'recorded_at' => now()->subSeconds(300 - $i * 25),
                'pulses' => 0,
                'litres' => 0,
                'flow_lpm' => 0,
                'relay_state' => true,
            ]);
        }

        $this->device->forceFill(['last_seen_at' => now(), 'relay_state' => true])->save();

        app(AnomalyDetector::class)->evaluate($this->device);

        $this->assertDatabaseHas('alerts', [
            'device_id' => $this->device->id,
            'type' => 'sensor_fault',
        ]);
    }
}
