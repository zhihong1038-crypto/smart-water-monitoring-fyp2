<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class ResetDemoAccounts extends Command
{
    protected $signature = 'water:demo {--password=password : Password to set on every demo account}';

    protected $description = 'Create or reset the demo houseowner/resident accounts';

    public function handle(): int
    {
        $password = (string) $this->option('password');

        $accounts = [
            ['name' => 'Aiman Hakim', 'email' => 'owner@water.test', 'role' => 'houseowner'],
            ['name' => 'Nurul Izzah', 'email' => 'resident@water.test', 'role' => 'resident'],
            ['name' => 'Kumar Raj', 'email' => 'tenant2@water.test', 'role' => 'resident'],
        ];

        $owner = User::updateOrCreate(
            ['email' => 'owner@water.test'],
            [
                'name' => $accounts[0]['name'],
                'role' => 'houseowner',
                'password' => Hash::make($password),
            ]
        );

        foreach ($accounts as $index => $account) {
            $user = User::updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'role' => $account['role'],
                    'houseowner_id' => $account['role'] === 'resident' ? $owner->id : null,
                    'password' => Hash::make($password),
                ]
            );

            if ($account['role'] === 'resident' && $index === 1 && $user->subUnitsAssigned()->doesntExist()) {
                $firstUnit = $owner->subUnitsOwned()->orderBy('id')->first();

                if ($firstUnit && $firstUnit->resident_id === null) {
                    $firstUnit->update(['resident_id' => $user->id]);
                }
            }

            $this->line(sprintf('  %-22s %s', $user->email, $user->role));
        }

        $this->info('Demo accounts ready. Password: '.$password);

        return self::SUCCESS;
    }
}
