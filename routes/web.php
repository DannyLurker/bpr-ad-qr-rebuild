<?php

use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Bff\ContractPingController;
use App\Http\Controllers\Bff\DestroyLobbyDeviceController;
use App\Http\Controllers\Bff\DestroyUserController;
use App\Http\Controllers\Bff\DownloadBulkQrPdfController;
use App\Http\Controllers\Bff\DownloadQrTokenPdfController;
use App\Http\Controllers\Bff\IndexActivityLogsController;
use App\Http\Controllers\Bff\IndexDiagnosticsController;
use App\Http\Controllers\Bff\IndexLobbyDevicesController;
use App\Http\Controllers\Bff\IndexLobbyDeviceSessionsController;
use App\Http\Controllers\Bff\IndexTransactionLogsController;
use App\Http\Controllers\Bff\IndexUsersController;
use App\Http\Controllers\Bff\KioskController;
use App\Http\Controllers\Bff\LobbyDeviceHeartbeatController;
use App\Http\Controllers\Bff\LookupCustomerByAccountController;
use App\Http\Controllers\Bff\LookupCustomerByCifController;
use App\Http\Controllers\Bff\ResetCustomerPinController;
use App\Http\Controllers\Bff\ResetUserPasswordController;
use App\Http\Controllers\Bff\ShowCustomerPinController;
use App\Http\Controllers\Bff\ShowSystemSettingsController;
use App\Http\Controllers\Bff\StoreLobbyDeviceController;
use App\Http\Controllers\Bff\StoreQrTokenController;
use App\Http\Controllers\Bff\StoreUserController;
use App\Http\Controllers\Bff\TerminateLobbyDeviceSessionController;
use App\Http\Controllers\Bff\TestPrintController;
use App\Http\Controllers\Bff\UpdateLobbyDeviceController;
use App\Http\Controllers\Bff\UpdateSystemSettingsController;
use App\Http\Controllers\Bff\UpdateUserController;
use App\Http\Controllers\Bff\ValidateBulkQrController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Kiosk\KioskExitController;
use App\Http\Controllers\Kiosk\QrRedirectController;
use App\Http\Controllers\Kiosk\ReceiptGeneratorController;
use App\Http\Controllers\LogViewerController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('q/{code}', QrRedirectController::class)
    ->where('code', '[0-9A-HJKMNP-TV-Z]{12}')
    ->name('q.resolve');

Route::middleware(['auth', 'active', 'password.changed', 'role:super_admin,admin'])->group(function (): void {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::inertia('qr-generator', 'qr/QrGenerator')->name('qr-generator');
    Route::inertia('qr-generator/bulk', 'qr/BulkQrGenerator')->name('qr-generator.bulk');
    Route::inertia('customer-lookup', 'customers/BalancePinLookup')->name('customer-lookup');
    Route::inertia('kiosk-sessions', 'kiosk-sessions/Index')->name('kiosk-sessions.index');
});

Route::middleware(['auth', 'active', 'password.changed', 'role:super_admin'])->group(function (): void {
    Route::inertia('diagnostics', 'diagnostics/Index')->name('diagnostics.index');
    Route::get('logs', LogViewerController::class)->name('logs.index');
});

Route::middleware(['auth', 'active', 'lobby.lock'])->group(function (): void {
    Route::get('password/force-change', [ForcePasswordChangeController::class, 'edit'])
        ->name('password.force-change');

    Route::put('password/force-change', [ForcePasswordChangeController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.force-change.update');
});

Route::middleware(['auth', 'active', 'password.changed', 'role:lobby_device', 'lobby.lock'])->group(function (): void {
    Route::get('receipt-generator', ReceiptGeneratorController::class)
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

        Route::prefix('kiosk')
            ->name('kiosk.')
            ->middleware('role:lobby_device')
            ->group(function (): void {
                Route::post('entry', [KioskController::class, 'enter'])->name('entry');
                Route::post('pin', [KioskController::class, 'verifyPin'])->middleware('throttle:kiosk-pin')->name('pin');
                Route::post('pin/change', [KioskController::class, 'changePin'])->middleware('throttle:kiosk-pin')->name('pin.change');
                Route::get('customer', [KioskController::class, 'customer'])->name('customer');
                Route::post('transaction', [KioskController::class, 'selectTransaction'])->name('transaction');
                Route::post('slips/preview', [KioskController::class, 'previewSlip'])->name('slips.preview');
                Route::post('slips/print', [KioskController::class, 'printSlip'])->name('slips.print');
                Route::post('reset', [KioskController::class, 'reset'])->name('reset');
            });

        Route::get('/customer-pins/{cif}', ShowCustomerPinController::class)
            ->middleware('role:super_admin,admin')
            ->where('cif', '[0-9]{6}')
            ->name('customer-pins.show');

        Route::post('/customer-pins/{cif}/reset', ResetCustomerPinController::class)
            ->middleware('role:super_admin,admin')
            ->where('cif', '[0-9]{6}')
            ->name('customer-pins.reset');

        Route::post('qr-tokens', StoreQrTokenController::class)
            ->middleware('role:super_admin,admin')
            ->name('qr-tokens.store');

        Route::post('qr-tokens/bulk/validate', ValidateBulkQrController::class)
            ->middleware('role:super_admin,admin')
            ->name('qr-tokens.bulk.validate');

        Route::post('qr-tokens/bulk/pdf', DownloadBulkQrPdfController::class)
            ->middleware('role:super_admin,admin')
            ->name('qr-tokens.bulk.pdf');

        Route::get('/settings', ShowSystemSettingsController::class)
            ->middleware('role:super_admin')
            ->name('settings.show');

        Route::put('/settings', UpdateSystemSettingsController::class)
            ->middleware('role:super_admin')
            ->name('settings.update');

        Route::get('/users', IndexUsersController::class)
            ->middleware('role:super_admin')
            ->name('users.index');

        Route::post('/users', StoreUserController::class)
            ->middleware('role:super_admin')
            ->name('users.store');

        Route::patch('/users/{user}', UpdateUserController::class)
            ->middleware('role:super_admin')
            ->name('users.update');

        Route::delete('/users/{user}', DestroyUserController::class)
            ->middleware('role:super_admin')
            ->name('users.destroy');

        Route::post('/users/{user}/reset-password', ResetUserPasswordController::class)
            ->middleware('role:super_admin')
            ->name('users.reset-password');

        Route::get('/lobby-devices', IndexLobbyDevicesController::class)
            ->middleware('role:super_admin')
            ->name('lobby-devices.index');

        Route::post('/lobby-devices', StoreLobbyDeviceController::class)
            ->middleware('role:super_admin')
            ->name('lobby-devices.store');

        Route::patch('/lobby-devices/{lobbyDevice}', UpdateLobbyDeviceController::class)
            ->middleware('role:super_admin')
            ->name('lobby-devices.update');

        Route::delete('/lobby-devices/{lobbyDevice}', DestroyLobbyDeviceController::class)
            ->middleware('role:super_admin')
            ->name('lobby-devices.destroy');

        Route::get('/lobby-device-sessions', IndexLobbyDeviceSessionsController::class)
            ->middleware('role:super_admin,admin')
            ->name('lobby-device-sessions.index');

        Route::post('/lobby-device-sessions/{lobbyDeviceSession}/terminate', TerminateLobbyDeviceSessionController::class)
            ->middleware('role:super_admin,admin')
            ->name('lobby-device-sessions.terminate');

        Route::get('/activity-logs', IndexActivityLogsController::class)
            ->middleware('role:super_admin')
            ->name('activity-logs.index');

        Route::get('/diagnostics', IndexDiagnosticsController::class)
            ->middleware('role:super_admin')
            ->name('diagnostics.index');

        Route::post('/diagnostics/test-print', TestPrintController::class)
            ->middleware('role:super_admin')
            ->name('diagnostics.test-print');

        Route::get('/transaction-logs', IndexTransactionLogsController::class)
            ->middleware('role:super_admin')
            ->name('transaction-logs.index');

        Route::get('qr-tokens/{code}/pdf', DownloadQrTokenPdfController::class)
            ->middleware('role:super_admin,admin')
            ->where('code', '[0-9A-HJKMNP-TV-Z]{12}')
            ->name('qr-tokens.pdf');
    });

Route::post('bff/lobby-device/heartbeat', LobbyDeviceHeartbeatController::class)
    ->middleware(['auth', 'active', 'role:lobby_device', 'lobby.lock', 'throttle:60,1'])
    ->name('bff.lobby-device.heartbeat');

require __DIR__.'/settings.php';
