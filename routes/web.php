<?php

use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Bff\ContractPingController;
use App\Http\Controllers\Bff\DownloadQrTokenPdfController;
use App\Http\Controllers\Bff\LobbyDeviceHeartbeatController;
use App\Http\Controllers\Bff\LookupCustomerByAccountController;
use App\Http\Controllers\Bff\LookupCustomerByCifController;
use App\Http\Controllers\Bff\StoreQrTokenController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Kiosk\KioskExitController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::middleware(['auth', 'active', 'password.changed', 'role:super_admin,admin'])->group(function (): void {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::inertia('qr-generator', 'qr/QrGenerator')->name('qr-generator');
});

Route::middleware(['auth', 'active', 'lobby.lock'])->group(function (): void {
    Route::get('password/force-change', [ForcePasswordChangeController::class, 'edit'])
        ->name('password.force-change');

    Route::put('password/force-change', [ForcePasswordChangeController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.force-change.update');
});

Route::middleware(['auth', 'active', 'password.changed', 'role:lobby_device', 'lobby.lock'])->group(function (): void {
    Route::inertia('receipt-generator', 'kiosk/ReceiptGenerator')
        ->name('kiosk.receipt-generator');
});

Route::post('kiosk/exit', KioskExitController::class)
    ->middleware(['auth', 'active', 'role:lobby_device', 'lobby.lock'])
    ->name('kiosk.exit');

Route::prefix('bff')
    ->name('bff.')
    ->middleware(['auth', 'active', 'password.changed', 'role:super_admin,admin,lobby_device', 'lobby.lock', 'throttle:60,1'])
    ->group(function (): void {
        Route::get('/contract-ping', ContractPingController::class)
            ->name('contract-ping');

        Route::post('/master-data/lookup-cif', LookupCustomerByCifController::class)
            ->name('master-data.lookup-cif');

        Route::post('/master-data/lookup-account', LookupCustomerByAccountController::class)
            ->name('master-data.lookup-account');

        Route::post('qr-tokens', StoreQrTokenController::class)
            ->middleware('role:super_admin,admin')
            ->name('qr-tokens.store');

        Route::get('qr-tokens/{code}/pdf', DownloadQrTokenPdfController::class)
            ->middleware('role:super_admin,admin')
            ->where('code', '[0-9A-HJKMNP-TV-Z]{12}')
            ->name('qr-tokens.pdf');
    });

Route::post('bff/lobby-device/heartbeat', LobbyDeviceHeartbeatController::class)
    ->middleware(['auth', 'active', 'role:lobby_device', 'lobby.lock', 'throttle:60,1'])
    ->name('bff.lobby-device.heartbeat');

require __DIR__.'/settings.php';
