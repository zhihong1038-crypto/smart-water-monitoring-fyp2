<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AuthController as ApiAuthController;
use App\Http\Controllers\Api\DashboardController as ApiDashboardController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PumpTestController as ApiPumpTestController;
use App\Http\Controllers\Api\TelemetryController;
use App\Http\Controllers\Api\UnitController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Device / mobile API (v1)
|--------------------------------------------------------------------------
| Device routes authenticate with the per-device bearer token issued when a
| node is paired. User routes use Sanctum tokens (mobile) — see /auth/login.
*/

Route::prefix('v1')->group(function () {
    // Device ingest — authenticated by device token, not a user.
    Route::middleware('device')->group(function () {
        Route::post('telemetry', [TelemetryController::class, 'store']);
        Route::post('heartbeat', [TelemetryController::class, 'heartbeat']);
        Route::get('device/command', [TelemetryController::class, 'command']);
    });

    // Mobile app auth
    Route::post('auth/login', [ApiAuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('auth/me', [ApiAuthController::class, 'me']);
        Route::post('auth/logout', [ApiAuthController::class, 'logout']);

        Route::put('profile', [ProfileController::class, 'update']);
        Route::put('units/{unit}/resident', [ProfileController::class, 'updateResident']);

        Route::get('dashboard', [ApiDashboardController::class, 'index']);
        Route::get('units/{unit}', [ApiDashboardController::class, 'show']);
        Route::put('units/{unit}/settings', [UnitController::class, 'updateSettings']);
        Route::get('units/{unit}/export', [UnitController::class, 'export']);
        Route::post('units/{unit}/relay', [ApiDashboardController::class, 'relay']);
        Route::post('units/{unit}/ai/analyze', [ApiDashboardController::class, 'analyze']);
        Route::post('units/{unit}/ai/chat', [ApiDashboardController::class, 'chat']);
        Route::post('units/{unit}/evaluate', [ApiDashboardController::class, 'evaluate']);
        Route::post('units/{unit}/test', [ApiPumpTestController::class, 'store']);
        Route::delete('units/{unit}/test', [ApiPumpTestController::class, 'destroy']);

        Route::get('alerts', [AlertController::class, 'index']);
        Route::post('alerts/{alert}/acknowledge', [AlertController::class, 'acknowledge']);
    });
});
