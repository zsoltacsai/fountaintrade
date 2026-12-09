<?php

declare(strict_types=1);

use FountainTrade\Pos\Http\Controllers\DeviceApiController;
use FountainTrade\Pos\Http\Controllers\DisplayApiController;
use FountainTrade\Pos\Http\Controllers\MobileCountController;
use FountainTrade\Pos\Http\Middleware\AuthenticatePosDevice;
use FountainTrade\Pos\Http\Middleware\AuthenticatePosDisplay;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/pos')
    ->name('pos.api.')
    ->group(function (): void {
        Route::post('pair', [DeviceApiController::class, 'pair'])
            ->middleware('throttle:pos-pair')
            ->name('pair');

        Route::post('display/pair', [DisplayApiController::class, 'pair'])
            ->middleware('throttle:pos-pair')
            ->name('display.pair');

        Route::middleware(['throttle:pos-api', AuthenticatePosDisplay::class])
            ->get('display/state', [DisplayApiController::class, 'state'])
            ->name('display.state');

        Route::middleware(['throttle:pos-api', AuthenticatePosDevice::class])->group(function (): void {
            Route::get('ping', [DeviceApiController::class, 'ping'])->name('ping');
            Route::get('catalog', [DeviceApiController::class, 'catalog'])->name('catalog');
            Route::post('sales', [DeviceApiController::class, 'storeSale'])->name('sales.store');
            Route::post('returns', [DeviceApiController::class, 'storeReturn'])->name('returns.store');
            Route::post('display/pairing-code', [DisplayApiController::class, 'pairingCode'])->name('display.pairing-code');
            Route::put('display', [DisplayApiController::class, 'publish'])->name('display.publish');
            Route::get('stock-take', [MobileCountController::class, 'show'])->name('stock-take.show');
            Route::put('stock-take/counts', [MobileCountController::class, 'submit'])->name('stock-take.counts');
        });
    });
