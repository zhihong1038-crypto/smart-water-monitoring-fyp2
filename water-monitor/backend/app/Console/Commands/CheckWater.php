<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\Analytics\AnomalyDetector;
use Illuminate\Console\Command;

class CheckWater extends Command
{
    protected $signature = 'water:check';

    protected $description = 'Run leak/anomaly detection for every paired device';

    public function handle(AnomalyDetector $detector): int
    {
        $created = 0;

        Device::with('subUnit')->chunkById(200, function ($devices) use ($detector, &$created) {
            foreach ($devices as $device) {
                foreach ($detector->evaluate($device) as $alert) {
                    $created++;
                    $this->line(sprintf(
                        '  %s  %-16s %s',
                        $device->serial_number,
                        $alert->type,
                        $alert->message
                    ));
                }
            }
        });

        $this->info("water:check done — {$created} alert(s) created.");

        return self::SUCCESS;
    }
}
