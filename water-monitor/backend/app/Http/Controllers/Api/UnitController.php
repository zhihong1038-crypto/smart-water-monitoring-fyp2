<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SubUnit;
use App\Services\Analytics\WaterAnalytics;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UnitController extends Controller
{
    public function updateSettings(Request $request, SubUnit $unit)
    {
        abort_unless($unit->isAccessibleBy($request->user()), 403);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'location' => ['sometimes', 'nullable', 'string', 'max:120'],
            'monthly_limit_litres' => ['sometimes', 'numeric', 'min:1', 'max:1000000'],
            'warning_percent' => ['sometimes', 'integer', 'min:10', 'max:100'],
            'leak_threshold_lpm' => ['sometimes', 'numeric', 'min:0.05', 'max:20'],
            'continuous_flow_minutes' => ['sometimes', 'integer', 'min:2', 'max:180'],
            'night_start' => ['sometimes', 'date_format:H:i'],
            'night_end' => ['sometimes', 'date_format:H:i'],
            'ai_enabled' => ['sometimes', 'boolean'],
        ]);

        // Pump control is manual only — never accept an auto-shutoff setting.
        $data['auto_shutoff_enabled'] = false;

        $unit->update($data);

        return response()->json([
            'ok' => true,
            'unit' => $unit->fresh(),
        ]);
    }

    public function export(SubUnit $unit, WaterAnalytics $analytics)
    {
        abort_unless($unit->isAccessibleBy(auth()->user()), 403);

        $device = $unit->devices()->orderByDesc('last_seen_at')->first();
        $rows = $device ? $analytics->dailySeries($device, 90) : [];
        $filename = 'water-report-'.Str::slug($unit->name).'-'.now()->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($rows, $unit, $device) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Unit', $unit->name, 'Code', $unit->code, 'Device', $device?->serial_number]);
            fputcsv($out, []);
            fputcsv($out, ['Date', 'Total litres', 'Peak L/min', 'Leak litres', 'Est. cost RM']);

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
