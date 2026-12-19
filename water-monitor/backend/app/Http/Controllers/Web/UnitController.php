<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Device;
use App\Models\SubUnit;
use App\Models\User;
use App\Services\Ai\WaterAnalyst;
use App\Services\Ai\WaterAssistant;
use App\Services\Analytics\WaterAnalytics;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UnitController extends Controller
{
    public function store(Request $request)
    {
        abort_unless($request->user()->isHouseowner(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:120'],
            'monthly_limit_litres' => ['required', 'numeric', 'min:1', 'max:1000000'],
        ]);

        $unit = $request->user()->subUnitsOwned()->create($data);

        return redirect()->route('units.show', $unit)->with('status', 'Sub-unit created.');
    }

    public function updateSettings(Request $request, SubUnit $unit)
    {
        $this->authorizeUnit($unit);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'location' => ['nullable', 'string', 'max:120'],
            'monthly_limit_litres' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'warning_percent' => ['required', 'integer', 'min:10', 'max:100'],
            'leak_threshold_lpm' => ['required', 'numeric', 'min:0.05', 'max:20'],
            'continuous_flow_minutes' => ['required', 'integer', 'min:2', 'max:180'],
            'night_start' => ['required', 'date_format:H:i'],
            'night_end' => ['required', 'date_format:H:i'],
            'ai_enabled' => ['nullable', 'boolean'],
            'auto_shutoff_enabled' => ['nullable', 'boolean'],
        ]);

        $unit->update([
            ...$data,
            'ai_enabled' => $request->boolean('ai_enabled'),
            'auto_shutoff_enabled' => false, // manual-only pump control
        ]);

        return back()->with('status', 'Thresholds saved.');
    }

    public function pairDevice(Request $request, SubUnit $unit)
    {
        $this->authorizeUnit($unit);

        $data = $request->validate([
            'serial_number' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:80'],
            'sim_scale' => ['nullable', 'numeric', 'min:1', 'max:100'],
        ]);

        if (Device::where('serial_number', $data['serial_number'])->exists()) {
            return back()->withErrors(['serial_number' => 'That serial number is already paired.']);
        }

        [$plain, $hash] = Device::generateToken();

        $device = $unit->devices()->create([
            'serial_number' => $data['serial_number'],
            'name' => $data['name'],
            'token_hash' => $hash,
            'pulses_per_litre' => (int) config('water.pulses_per_litre', 5880),
            'sim_scale' => (float) ($data['sim_scale'] ?? 6.0),
        ]);

        return back()
            ->with('status', 'Device paired. Copy the token now — it is shown only once.')
            ->with('device_token', $plain)
            ->with('device_serial', $device->serial_number);
    }

    public function updateDeviceScale(Request $request, SubUnit $unit, Device $device)
    {
        $this->authorizeUnit($unit);
        abort_unless((int) $device->sub_unit_id === (int) $unit->id, 404);

        $data = $request->validate([
            'sim_scale' => ['required', 'numeric', 'min:1', 'max:100'],
        ]);

        $device->update(['sim_scale' => (float) $data['sim_scale']]);

        return back()->with('status', 'Simulation scale updated. It applies to new telemetry.');
    }

    public function relay(Request $request, SubUnit $unit)
    {
        $this->authorizeUnit($unit);

        $data = $request->validate(['state' => ['required', 'boolean']]);

        $device = $unit->devices()->orderByDesc('last_seen_at')->first();
        abort_if(! $device, 404, 'No device paired to this unit.');

        $device->forceFill([
            'desired_relay_state' => (bool) $data['state'],
            'relay_updated_at' => now(),
        ])->save();

        return response()->json([
            'ok' => true,
            'relay' => (bool) $data['state'],
            'device' => $device->serial_number,
        ]);
    }

    public function analyze(SubUnit $unit, WaterAnalyst $analyst)
    {
        $this->authorizeUnit($unit);

        return response()->json($analyst->analyze($unit));
    }

    public function chat(Request $request, SubUnit $unit, WaterAssistant $assistant)
    {
        $this->authorizeUnit($unit);

        $data = $request->validate(['question' => ['required', 'string', 'max:500']]);

        return response()->json($assistant->ask($unit, $data['question']));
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

        return back()->with('status', 'Alert acknowledged.');
    }

    public function assignResident(Request $request, SubUnit $unit)
    {
        $this->authorizeUnit($unit);

        $data = $request->validate(['email' => ['required', 'email']]);

        $resident = User::where('email', $data['email'])->where('role', 'resident')->first();

        if (! $resident) {
            return back()->withErrors(['email' => 'No resident account with that email. Ask them to sign up first.']);
        }

        $unit->update(['resident_id' => $resident->id]);

        return back()->with('status', 'Resident assigned to '.$unit->name.'.');
    }

    public function updateResident(Request $request, SubUnit $unit)
    {
        $this->authorizeUnit($unit);
        abort_unless($request->user()->isHouseowner(), 403);

        $resident = $unit->resident;
        abort_if(! $resident, 404, 'No resident assigned to this unit.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $resident->update($data);

        return back()->with('status', 'Resident details updated.');
    }

    public function export(SubUnit $unit, WaterAnalytics $analytics)
    {
        $this->authorizeUnit($unit);

        $device = $unit->devices()->orderByDesc('last_seen_at')->first();
        $rows = $device ? $analytics->dailySeries($device, 90) : [];

        $filename = 'water-report-'.Str::slug($unit->name).'-'.now()->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($rows, $unit, $device) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Unit', $unit->name, 'Code', $unit->code, 'Device', $device?->serial_number]);
            fputcsv($out, []);
            fputcsv($out, ['Date', 'Total litres', 'Peak L/min', 'Leak litres', 'Est. cost RM (m3 @ '.config('water.tariff_per_m3').')']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['date'],
                    $row['litres'],
                    $row['peak_lpm'],
                    $row['leak_litres'],
                    number_format($row['litres'] / 1000 * (float) config('water.tariff_per_m3', 2.16), 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
