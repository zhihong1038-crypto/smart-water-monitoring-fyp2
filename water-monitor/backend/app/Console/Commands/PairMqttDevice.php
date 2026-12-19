<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Models\SubUnit;
use Illuminate\Console\Command;

class PairMqttDevice extends Command
{
    protected $signature = 'water:pair-mqtt
        {unit=1 : Sub-unit id}
        {serial=esp32_c3 : MQTT topic device id}
        {--scale=6 : Simulation scale}
        {--name=ESP32-C3 MQTT}';

    protected $description = 'Create/rotate the device token used by the MQTT bridge';

    public function handle(): int
    {
        $unit = SubUnit::find((int) $this->argument('unit'));

        if (! $unit) {
            $this->error('Sub-unit not found.');

            return self::FAILURE;
        }

        [$plain, $hash] = Device::generateToken();

        $device = Device::updateOrCreate(
            ['serial_number' => (string) $this->argument('serial')],
            [
                'sub_unit_id' => $unit->id,
                'name' => (string) $this->option('name'),
                'token_hash' => $hash,
                'sim_scale' => (float) $this->option('scale'),
                'firmware_version' => 'mqtt-1.0',
            ]
        );

        $this->line('device_id='.$device->id);
        $this->line('serial='.$device->serial_number);
        $this->line('unit='.$unit->name);
        $this->line('sim_scale='.$device->sim_scale);
        $this->line('token='.$plain);

        return self::SUCCESS;
    }
}
