<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Device;
use App\Models\PumpTest;
use App\Models\SubUnit;
use App\Services\Analytics\AnomalyDetector;
use App\Services\Analytics\WaterAnalytics;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly WaterAnalytics $analytics) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $units = $user->accessibleSubUnits()->with('devices', 'resident')->get();

        if ($user->isResident() && $units->count() === 1) {
            return redirect()->route('units.show', $units->first());
        }

        $summaries = $units->map(fn (SubUnit $unit) => array_merge(
            $this->analytics->unitSummary($unit),
            [
                'forecast' => ($device = $this->primaryDevice($unit))
                    ? $this->analytics->forecast($device)
                    : null,
                'resident' => $unit->resident?->name,
            ]
        ))->sortByDesc('active_alerts')->values();

        $alerts = Alert::whereIn('sub_unit_id', $units->pluck('id'))
            ->active()
            ->latest('detected_at')
            ->limit(6)
            ->get();

        $tariff = (float) config('water.tariff_per_m3', 2.16);

        return view('dashboard', [
            'summaries' => $summaries,
            'alerts' => $alerts,
            'totals' => [
                'today' => round($summaries->sum('today_litres'), 1),
                'month' => round($summaries->sum('month_to_date_litres'), 1),
                'limit' => round($summaries->sum('monthly_limit_litres'), 1),
                'units' => $summaries->count(),
                'online' => $summaries->where('is_online', true)->count(),
                'cost' => round($summaries->sum('month_to_date_litres') / 1000 * $tariff, 2),
                'projected_cost' => round($summaries->sum(fn ($u) => $u['forecast']['projected_month_end_litres'] ?? 0) / 1000 * $tariff, 2),
            ],
        ]);
    }

    public function unit(Request $request, SubUnit $unit, AnomalyDetector $detector)
    {
        $this->authorizeUnit($unit);
        $unit->load('devices', 'resident', 'houseowner');

        $device = $this->primaryDevice($unit);

        if ($request->user()->isResident()) {
            return $this->simpleView($request, $unit, $device);
        }

        return $this->fullView($unit, $detector);
    }

    private function fullView(SubUnit $unit, AnomalyDetector $detector)
    {
        $device = $this->primaryDevice($unit);

        // Opportunistic check so the demo shows alerts even without a queue worker.
        if ($device && $device->last_seen_at?->gt(now()->subMinutes(2))) {
            $detector->evaluate($device);
        }

        $insight = $unit->aiInsights()
            ->where('kind', 'diagnosis')
            ->latest('created_at')
            ->first();

        $forecast = $device ? $this->analytics->forecast($device) : null;
        $tariff = (float) config('water.tariff_per_m3', 2.16);
        $bill = (($forecast['month_to_date_litres'] ?? 0) / 1000) * $tariff;
        $projectedBill = (($forecast['projected_month_end_litres'] ?? 0) / 1000) * $tariff;

        return view('units.show', [
            'unit' => $unit,
            'device' => $device,
            'summary' => $device ? $this->analytics->summary($device) : null,
            'forecast' => $forecast,
            'tariff' => $tariff,
            'bill' => $bill,
            'projected_bill' => $projectedBill,
            'daily' => $device ? $this->analytics->dailySeries($device, 30) : [],
            'buckets' => $device ? $this->analytics->recentBuckets($device, 24) : [],
            'alerts' => $unit->alerts()->latest('detected_at')->limit(15)->get(),
            'insight' => $insight,
            'aiConfigured' => ! empty(config('water.ai.key')),
            'test' => $device ? \App\Models\PumpTest::activeFor($device) : null,
        ]);
    }

    public function live(SubUnit $unit, AnomalyDetector $detector)
    {
        $this->authorizeUnit($unit);

        $device = $this->primaryDevice($unit);
        $test = $device ? PumpTest::activeFor($device) : null;

        // During the demo's leak phase, evaluate on every poll so the alert
        // appears while the moderator is watching, without waiting for ingest.
        if ($device && $test?->phase() === 'leak') {
            $detector->evaluate($device);
        }

        $active = $unit->alerts()->active()->latest('detected_at')->limit(5)->get();

        return response()->json([
            'summary' => $device ? $this->analytics->summary($device) : null,
            'buckets' => $device ? $this->analytics->recentBuckets($device, 24) : [],
            'alerts' => $active,
            'test' => $test?->state(),
            'status' => $this->residentStatus($device, $active),
        ]);
    }

    /**
     * Full detail page, reachable from the resident summary via "More details".
     */
    public function details(Request $request, SubUnit $unit, AnomalyDetector $detector)
    {
        $this->authorizeUnit($unit);
        $unit->load('devices', 'resident', 'houseowner');

        return $this->fullView($unit, $detector);
    }

    /**
     * One screen, one answer: is the water installation normal right now?
     */
    private function simpleView(Request $request, SubUnit $unit, ?Device $device)
    {
        // Residents only see what is current; weeks-old alerts stay in the
        // detailed view so the simple screen never cries wolf.
        $alerts = $unit->alerts()
            ->active()
            ->where('detected_at', '>=', now()->subDay())
            ->latest('detected_at')
            ->get();
        $summary = $device ? $this->analytics->summary($device) : null;

        return view('units.simple', [
            'unit' => $unit,
            'device' => $device,
            'summary' => $summary,
            'alerts' => $alerts,
            'status' => $this->residentStatus($device, $alerts),
        ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Alert>  $alerts
     * @return array{key: string, label: string, message: string}
     */
    private function residentStatus(?Device $device, $alerts): array
    {
        // A leak only wins if it is happening now. An alert that is hours old on
        // an offline node is not a live leak.
        $online = $device?->isOnline() ?? false;

        // A critical alert counts as a live leak when it is fresh, or whenever
        // the node is online and still reporting it. A cold alert on an offline
        // node falls through to "sensor offline" instead of crying wolf.
        $critical = $alerts->whereIn('type', ['continuous_leak', 'high_flow'])
            ->where('severity', 'critical')
            ->where('status', 'active')
            ->filter(fn (Alert $alert) => $online || $alert->detected_at?->gt(now()->subMinutes(10)));

        if ($critical->isNotEmpty()) {
            return [
                'key' => 'leak',
                'label' => 'Leak detected',
                'message' => 'Water is flowing when it should not be. Turn the main valve off and check the outlet line.',
            ];
        }

        if ($alerts->where('status', 'active')->isNotEmpty()) {
            return [
                'key' => 'attention',
                'label' => 'Check needed',
                'message' => 'Something needs a look, but there is no active leak right now.',
            ];
        }

        if (! $device || ! $device->isOnline()) {
            return [
                'key' => 'offline',
                'label' => 'Sensor offline',
                'message' => 'No readings are arriving. The water may still be fine — the monitor just cannot see it.',
            ];
        }

        return [
            'key' => 'normal',
            'label' => 'All normal',
            'message' => 'No leak, no unusual flow, and readings are arriving normally.',
        ];
    }

    private function primaryDevice(SubUnit $unit): ?Device
    {
        return $unit->devices()->orderByDesc('last_seen_at')->first()
            ?? $unit->devices()->first();
    }
}
