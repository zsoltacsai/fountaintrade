<?php

declare(strict_types=1);

use FountainTrade\Inventory\Http\Controllers\HelpController;
use FountainTrade\Inventory\Http\Controllers\LocationController;
use FountainTrade\Inventory\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant'])
    ->prefix('app/inventory')
    ->name('inventory.')
    ->group(function (): void {
        Route::get('help', [HelpController::class, 'show'])
            ->name('help');
        Route::get('locations', [LocationController::class, 'index'])
            ->name('locations.index');
        Route::post('locations', [LocationController::class, 'store'])
            ->name('locations.store');
        Route::put('locations/{location}', [LocationController::class, 'update'])
            ->whereNumber('location')
            ->name('locations.update');
        Route::delete('locations/{location}', [LocationController::class, 'destroy'])
            ->whereNumber('location')
            ->name('locations.destroy');
        Route::get('stock', [StockController::class, 'index'])
            ->name('stock.index');
        Route::post('stock/{location}/movements', [StockController::class, 'store'])
            ->whereNumber('location')
            ->name('stock.movements.store');
    });
