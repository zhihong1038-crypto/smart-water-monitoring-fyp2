<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\PumpTest;
use App\Models\SubUnit;
use App\Models\Telemetry;
use App\Models\User;
use App\Services\Analytics\AnomalyDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PumpTestRunTest extends TestCase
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
            'email' => 'test-owner@example.test',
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
            'serial_number' => 'TEST-C3-0001',
            'name' => 'Test node',
            'token_hash' => hash('sha256', 'token'),
            'is_online' => true,
            'last_seen_at' => now(),
            'relay_state' => false,
            'desired_relay_state' => false,
        ]);
    }

    public function test_normal_phase_commands_the_pump_on_and_leak_phase_off(): void
    {
        $test = PumpTest::create([
            'device_id' => $this->device->id,
            'sub_unit_id' => $this->unit->id,
            'normal_seconds' => 300,
            'leak_seconds' => 300,
            'started_at' => now(),
            'status' => PumpTest::RUNNING,
        ]);

        $this->assertSame('normal', $test->phase());
        $this->assertTrue($test->relayCommand());

        $test->forceFill(['started_at' => now()->subSeconds(320)])->save();
        $this->assertSame('leak', $test->fresh()->phase());
        $this->assertFalse($test->fresh()->relayCommand());

        $test->forceFill(['started_at' => now()->subSeconds(700)])->save();
        $this->assertNull($test->fresh()->relayCommand());
        $this->assertSame('finished', $test->fresh()->phase());
    }

    public function test_leak_phase_raises_a_demo_alert_that_is_cleared_on_finish(): void
    {
        $test = PumpTest::create([
            'device_id' => $this->device->id,
            'sub_unit_id' => $this->unit->id,
            'normal_seconds' => 60,
            'leak_seconds' => 60,
            'started_at' => now()->subSeconds(70),
            'status' => PumpTest::RUNNING,
        ]);

        for ($i = 0; $i < 8; $i++) {
            Telemetry::create([
                'device_id' => $this->device->id,
                'recorded_at' => now()->subSeconds(5 * $i),
                'flow_lpm' => 2.0,
                'litres' => 0.2,
                'relay_state' => false,
                'source' => 'device',
            ]);
        }

        $alerts = app(AnomalyDetector::class)->evaluate($this->device);
        $leak = collect($alerts)->firstWhere('type', 'continuous_leak');

        $this->assertNotNull($leak, 'leak phase should raise a leak alert');
        $this->assertStringStartsWith('Test run:', $leak->message);
        $this->assertTrue((bool) data_get($leak->meta, 'demo'));

        $test->finish();

        $this->assertSame('resolved', $leak->fresh()->status);
        $this->assertNull(PumpTest::activeFor($this->device));
    }

    public function test_a_resident_gets_the_simple_status_view(): void
    {
        $resident = User::create([
            'name' => 'Test Resident',
            'email' => 'test-resident@example.test',
            'role' => 'resident',
            'password' => bcrypt('password'),
        ]);

        $this->unit->forceFill(['resident_id' => $resident->id])->save();

        $response = $this->actingAs($resident)->get("/units/{$this->unit->id}");

        $response->assertOk();
        $response->assertSee('More details');
        $response->assertDontSee('Leak test (demo)');
    }

    public function test_api_starts_and_stops_a_test_for_the_owner_only(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson("/api/v1/units/{$this->unit->id}/test", ['minutes' => 1])
            ->assertOk()
            ->assertJsonPath('test.phase', 'normal');

        $this->getJson("/api/v1/units/{$this->unit->id}")
            ->assertOk()
            ->assertJsonPath('test.phase', 'normal');

        $this->deleteJson("/api/v1/units/{$this->unit->id}/test")
            ->assertOk()
            ->assertJsonPath('test', null);

        $resident = User::create([
            'name' => 'Test Resident',
            'email' => 'test-resident-2@example.test',
            'role' => 'resident',
            'password' => bcrypt('password'),
        ]);
        $this->unit->forceFill(['resident_id' => $resident->id])->save();
        Sanctum::actingAs($resident);

        $this->postJson("/api/v1/units/{$this->unit->id}/test", ['minutes' => 1])
            ->assertForbidden();
    }
}
