<?php

use App\Http\Controllers\Bff\ContractPingController;
use App\Http\Controllers\Bff\LookupCustomerByAccountController;
use App\Http\Controllers\Bff\LookupCustomerByCifController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

Route::prefix('bff')
    ->name('bff.')
    ->middleware(['auth', 'throttle:60,1'])
    ->group(function (): void {
        Route::get('/contract-ping', ContractPingController::class)
            ->name('contract-ping');

        Route::post('/master-data/lookup-cif', LookupCustomerByCifController::class)
            ->name('master-data.lookup-cif');

        Route::post('/master-data/lookup-account', LookupCustomerByAccountController::class)
            ->name('master-data.lookup-account');
    });

require __DIR__.'/settings.php';
