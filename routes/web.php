<?php

use App\Http\Controllers\Bff\ContractPingController;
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
    });

require __DIR__.'/settings.php';
