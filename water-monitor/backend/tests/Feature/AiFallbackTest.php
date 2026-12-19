<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\SubUnit;
use App\Models\Telemetry;
use App\Models\User;
use App\Services\Ai\WaterAnalyst;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiFallbackTest extends TestCase
{
    use RefreshDatabase;

    private SubUnit $unit;

    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::create([
            'name' => 'AI Owner',
            'email' => 'ai@example.test',
            'role' => 'houseowner',
            'password' => bcrypt('password'),
        ]);

        $this->unit = $owner->subUnitsOwned()->create([
            'name' => 'AI-01',
            'monthly_limit_litres' => 5000,
            'warning_percent' => 75,
            'ai_enabled' => true,
        ]);

        $this->device = $this->unit->devices()->create([
            'serial_number' => 'AI-0001',
            'name' => 'AI node',
            'token_hash' => hash('sha256', 'ai-token'),
            'last_seen_at' => now(),
        ]);

        Telemetry::create([
            'device_id' => $this->device->id,
            'recorded_at' => now(),
            'pulses' => 588,
            'litres' => 10,
            'flow_lpm' => 2,
            'relay_state' => true,
        ]);
    }

    public function test_it_falls_back_to_rule_based_diagnosis_without_a_key(): void
    {
        config(['water.ai.key' => null]);

        $result = app(WaterAnalyst::class)->analyze($this->unit);

        $this->assertSame('rules', $result['source']);
        $this->assertArrayHasKey('headline', $result['payload']);
        $this->assertArrayHasKey('risk_level', $result['payload']);
        $this->assertArrayHasKey('recommendations', $result['payload']);

        $this->assertDatabaseHas('ai_insights', [
            'sub_unit_id' => $this->unit->id,
            'kind' => 'diagnosis',
        ]);
    }

    public function test_it_parses_a_deepseek_json_response(): void
    {
        config([
            'water.ai.key' => 'sk-test',
            'water.ai.enabled' => true,
            'water.ai.base_url' => 'https://api.deepseek.test',
        ]);

        Http::fake([
            'api.deepseek.test/*' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'headline' => 'Leak risk detected on the outlet line',
                            'risk_level' => 'high',
                            'forecast_comment' => 'Projection is near the monthly limit.',
                            'anomalies' => [[
                                'title' => 'Continuous flow',
                                'evidence' => '0.45 L/min for 15 minutes',
                                'action' => 'Inspect the valve',
                            ]],
                            'recommendations' => ['Close the isolation valve'],
                            'estimated_waste_rm' => 4.2,
                            'confidence' => 0.82,
                        ]),
                    ],
                ]],
                'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 80],
            ], 200),
        ]);

        $result = app(WaterAnalyst::class)->analyze($this->unit);

        $this->assertSame('deepseek', $result['source']);
        $this->assertSame('high', $result['payload']['risk_level']);
        $this->assertSame('Leak risk detected on the outlet line', $result['payload']['headline']);
        $this->assertSame(4.2, $result['payload']['estimated_waste_rm']);
    }

    public function test_unreachable_ai_does_not_break_the_diagnosis(): void
    {
        config([
            'water.ai.key' => 'sk-test',
            'water.ai.enabled' => true,
            'water.ai.base_url' => 'https://api.deepseek.test',
        ]);

        Http::fake([
            'api.deepseek.test/*' => Http::response(['error' => 'down'], 503),
        ]);

        $result = app(WaterAnalyst::class)->analyze($this->unit);

        $this->assertSame('rules', $result['source']);
        $this->assertNotEmpty($result['payload']['headline']);
    }
}
