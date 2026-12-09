<?php

declare(strict_types=1);

use FountainTrade\Pos\Http\Controllers\DeviceApiController;
use FountainTrade\Pos\Http\Middleware\AuthenticatePosDevice;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/pos')
    ->name('pos.api.')
    ->group(function (): void {
        Route::post('pair', [DeviceApiController::class, 'pair'])
            ->middleware('throttle:pos-pair')
            ->name('pair');

        Route::middleware(['throttle:pos-api', AuthenticatePosDevice::class])->group(function (): void {
            Route::get('ping', [DeviceApiController::class, 'ping'])->name('ping');
            Route::get('catalog', [DeviceApiController::class, 'catalog'])->name('catalog');
            Route::post('sales', [DeviceApiController::class, 'storeSale'])->name('sales.store');
            Route::post('returns', [DeviceApiController::class, 'storeReturn'])->name('returns.store');
        });
    });
