<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    public function index(Request $request)
    {
        $unitIds = $request->user()->accessibleSubUnits()->pluck('id');

        return response()->json([
            'alerts' => Alert::with('subUnit:id,name,code')
                ->whereIn('sub_unit_id', $unitIds)
                ->latest('detected_at')
                ->limit(100)
                ->get(),
        ]);
    }

    public function acknowledge(Request $request, Alert $alert)
    {
        $unit = $alert->subUnit;

        abort_unless($unit && $unit->isAccessibleBy($request->user()), 403);

        $alert->update([
            'status' => 'acknowledged',
            'acknowledged_by' => $request->user()->id,
            'acknowledged_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'alert' => $alert->fresh(),
        ]);
    }
}
