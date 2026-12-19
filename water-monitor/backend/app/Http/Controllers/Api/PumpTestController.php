<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PumpTest;
use App\Models\SubUnit;
use Illuminate\Http\Request;

class PumpTestController extends Controller
{
    public function store(Request $request, SubUnit $unit)
    {
        abort_unless(
            $request->user()->isHouseowner() && $unit->isAccessibleBy($request->user()),
            403
        );

        $data = $request->validate([
            'minutes' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);

        $device = $unit->devices()->orderByDesc('last_seen_at')->first();
        abort_if(! $device, 404, 'No device paired to this unit.');

        PumpTest::query()
            ->where('device_id', $device->id)
            ->where('status', PumpTest::RUNNING)
            ->get()
            ->each(fn (PumpTest $test) => $test->finish(PumpTest::CANCELLED));

        $seconds = ((int) ($data['minutes'] ?? 5)) * 60;

        $test = PumpTest::create([
            'device_id' => $device->id,
            'sub_unit_id' => $unit->id,
            'created_by' => $request->user()->id,
            'normal_seconds' => $seconds,
            'leak_seconds' => $seconds,
            'started_at' => now(),
            'status' => PumpTest::RUNNING,
        ]);

        return response()->json([
            'ok' => true,
            'test' => $test->state(),
        ]);
    }

    public function destroy(Request $request, SubUnit $unit)
    {
        abort_unless(
            $request->user()->isHouseowner() && $unit->isAccessibleBy($request->user()),
            403
        );

        $device = $unit->devices()->orderByDesc('last_seen_at')->first();

        if ($device) {
            PumpTest::query()
                ->where('device_id', $device->id)
                ->where('status', PumpTest::RUNNING)
                ->get()
                ->each(fn (PumpTest $test) => $test->finish(PumpTest::CANCELLED));
        }

        return response()->json(['ok' => true, 'test' => null]);
    }
}
