<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\PumpTestController;
use App\Http\Controllers\Web\UnitController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/units/{unit}', [DashboardController::class, 'unit'])->name('units.show');
    Route::get('/units/{unit}/live', [DashboardController::class, 'live'])->name('units.live');
    Route::get('/units/{unit}/details', [DashboardController::class, 'details'])->name('units.details');
    Route::post('/units/{unit}/test', [PumpTestController::class, 'store'])->name('units.test.start');
    Route::delete('/units/{unit}/test', [PumpTestController::class, 'destroy'])->name('units.test.stop');

    Route::post('/units', [UnitController::class, 'store'])->name('units.store');
    Route::put('/units/{unit}/settings', [UnitController::class, 'updateSettings'])->name('units.settings');
    Route::post('/units/{unit}/devices', [UnitController::class, 'pairDevice'])->name('units.devices.pair');
    Route::post('/units/{unit}/devices/{device}/scale', [UnitController::class, 'updateDeviceScale'])->name('units.devices.scale');
    Route::post('/units/{unit}/relay', [UnitController::class, 'relay'])->name('units.relay');
    Route::post('/units/{unit}/ai', [UnitController::class, 'analyze'])->name('units.ai');
    Route::post('/units/{unit}/chat', [UnitController::class, 'chat'])->name('units.chat');
    Route::post('/units/{unit}/resident', [UnitController::class, 'assignResident'])->name('units.resident');
    Route::put('/units/{unit}/resident', [UnitController::class, 'updateResident'])->name('units.resident.update');
    Route::get('/units/{unit}/export', [UnitController::class, 'export'])->name('units.export');
    Route::post('/alerts/{alert}/acknowledge', [UnitController::class, 'acknowledge'])->name('alerts.ack');
});
