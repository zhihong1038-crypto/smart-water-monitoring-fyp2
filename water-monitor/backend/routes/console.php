<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled work
|--------------------------------------------------------------------------
| Run with:  php artisan schedule:work
| (or a cron entry running `php artisan schedule:run` every minute)
*/

Schedule::command('water:check')
    ->everyMinute()
    ->withoutOverlapping();
