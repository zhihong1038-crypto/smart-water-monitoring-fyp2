<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Models\SubUnit;
use Illuminate\Console\Command;

class MergeMqttDevice extends Command
{
    protected $signature = 'water:merge-mqtt
        {unit=1 : Sub-unit id}
        {serial=esp32_c3 : Serial/topic id to keep}
        {--keep=WTR-ESP32-0001 : Existing seeded device whose history to keep}
        {--scale=6 : Simulation scale}';

    protected $description = 'Merge the MQTT device into the seeded device, keeping its history';

    public function handle(): int
    {
        $unit = SubUnit::find((int) $this->argument('unit'));

        if (! $unit) {
            $this->error('Sub-unit not found.');

            return self::FAILURE;
        }

        $keep = Device::where('sub_unit_id', $unit->id)
            ->where('serial_number', (string) $this->option('keep'))
            ->first();

        if (! $keep) {
            $this->error('Seeded device not found: '.$this->option('keep'));

            return self::FAILURE;
        }

        // Remove the duplicate MQTT device (and its zero-history telemetry).
        Device::where('sub_unit_id', $unit->id)
            ->where('serial_number', (string) $this->argument('serial'))
            ->where('id', '!=', $keep->id)
            ->delete();

        [$plain, $hash] = Device::generateToken();

        $keep->update([
            'serial_number' => (string) $this->argument('serial'),
            'name' => 'ESP32-C3 MQTT',
            'token_hash' => $hash,
            'sim_scale' => (float) $this->option('scale'),
            'firmware_version' => 'mqtt-1.0',
        ]);

        $this->line('device_id='.$keep->id);
        $this->line('serial='.$keep->serial_number);
        $this->line('unit='.$unit->name);
        $this->line('history_kept_for_device='.$keep->id);
        $this->line('token='.$plain);

        return self::SUCCESS;
    }
}
