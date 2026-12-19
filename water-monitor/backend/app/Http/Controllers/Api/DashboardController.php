<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Device;
use App\Models\PumpTest;
use App\Models\SubUnit;
use App\Services\Ai\WaterAnalyst;
use App\Services\Ai\WaterAssistant;
use App\Services\Analytics\AnomalyDetector;
use App\Services\Analytics\WaterAnalytics;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly WaterAnalytics $analytics) {}

    public function index(Request $request)
    {
        $units = $request->user()->accessibleSubUnits()->with('devices')->get();

        return response()->json([
            'tariff_rm_per_m3' => (float) config('water.tariff_per_m3', 2.16),
            'units' => $units->map(fn (SubUnit $unit) => array_merge(
                $this->analytics->unitSummary($unit),
                ['forecast' => $this->forecastFor($unit)]
            )),
            'active_alerts' => Alert::whereIn('sub_unit_id', $units->pluck('id'))->active()->count(),
        ]);
    }

    public function show(Request $request, SubUnit $unit)
    {
        abort_unless($unit->isAccessibleBy($request->user()), 403);

        $device = $this->primaryDevice($unit);
        $insight = $unit->aiInsights()->where('kind', 'diagnosis')->latest('created_at')->first();

        return response()->json([
            'tariff_rm_per_m3' => (float) config('water.tariff_per_m3', 2.16),
            'insight' => $insight ? [
                'source' => $insight->model ? 'deepseek' : 'rules',
                'model' => $insight->model,
                'payload' => $insight->payload,
                'generated_at' => $insight->created_at?->toIso8601String(),
            ] : null,
            'unit' => $this->analytics->unitSummary($unit),
            'forecast' => $device ? $this->analytics->forecast($device) : null,
            'live' => $device ? $this->analytics->summary($device) : null,
            'series' => $device ? $this->analytics->recentBuckets($device) : [],
            'daily' => $device ? $this->analytics->dailySeries($device, 30) : [],
            'alerts' => $unit->alerts()->latest('detected_at')->limit(20)->get(),
            'test' => $device ? PumpTest::activeFor($device)?->state() : null,
        ]);
    }

    public function analyze(Request $request, SubUnit $unit, WaterAnalyst $analyst)
    {
        abort_unless($unit->isAccessibleBy($request->user()), 403);

        return response()->json($analyst->analyze($unit));
    }

    public function chat(Request $request, SubUnit $unit, WaterAssistant $assistant)
    {
        abort_unless($unit->isAccessibleBy($request->user()), 403);

        $data = $request->validate(['question' => ['required', 'string', 'max:500']]);

        return response()->json($assistant->ask($unit, $data['question']));
    }

    public function relay(Request $request, SubUnit $unit)
    {
        abort_unless($unit->isAccessibleBy($request->user()), 403);

        $data = $request->validate(['state' => ['required', 'boolean']]);
        $device = $this->primaryDevice($unit);

        abort_if(! $device, 404, 'No device paired to this unit.');

        $device->forceFill([
            'desired_relay_state' => (bool) $data['state'],
            'relay_updated_at' => now(),
        ])->save();

        return response()->json(['ok' => true, 'relay' => (bool) $data['state']]);
    }

    public function evaluate(Request $request, SubUnit $unit, AnomalyDetector $detector)
    {
        abort_unless($unit->isAccessibleBy($request->user()), 403);

        $alerts = [];

        foreach ($unit->devices as $device) {
            $alerts = array_merge($alerts, $detector->evaluate($device));
        }

        return response()->json([
            'created' => count($alerts),
            'alerts' => collect($alerts)->map(fn ($a) => [
                'id' => $a->id, 'type' => $a->type, 'severity' => $a->severity, 'message' => $a->message,
            ]),
        ]);
    }

    private function forecastFor(SubUnit $unit): ?array
    {
        $device = $this->primaryDevice($unit);

        return $device ? $this->analytics->forecast($device) : null;
    }

    private function primaryDevice(SubUnit $unit): ?Device
    {
        return $unit->devices()->orderByDesc('last_seen_at')->first()
            ?? $unit->devices()->first();
    }
}
