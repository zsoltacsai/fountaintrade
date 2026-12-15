<?php

declare(strict_types=1);

use FountainTrade\Inventory\Http\Controllers\HelpController;
use FountainTrade\Inventory\Http\Controllers\LocationController;
use FountainTrade\Inventory\Http\Controllers\LotController;
use FountainTrade\Inventory\Http\Controllers\LowStockController;
use FountainTrade\Inventory\Http\Controllers\StockController;
use FountainTrade\Inventory\Http\Controllers\StockTakeController;
use FountainTrade\Inventory\Http\Controllers\StockTransferController;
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
        Route::get('lots', [LotController::class, 'index'])
            ->name('lots.index');
        Route::get('stock-takes', [StockTakeController::class, 'index'])
            ->name('stock-takes.index');
        Route::post('stock-takes', [StockTakeController::class, 'store'])
            ->name('stock-takes.store');
        Route::get('stock-takes/{stockTake}', [StockTakeController::class, 'show'])
            ->whereNumber('stockTake')
            ->name('stock-takes.show');
        Route::post('stock-takes/{stockTake}/counts', [StockTakeController::class, 'count'])
            ->whereNumber('stockTake')
            ->name('stock-takes.count');
        Route::post('stock-takes/{stockTake}/complete', [StockTakeController::class, 'complete'])
            ->whereNumber('stockTake')
            ->name('stock-takes.complete');
        Route::delete('stock-takes/{stockTake}/lines/{product}', [StockTakeController::class, 'removeLine'])
            ->whereNumber(['stockTake', 'product'])
            ->name('stock-takes.lines.destroy');
        Route::post('stock-takes/{stockTake}/cancel', [StockTakeController::class, 'cancel'])
            ->whereNumber('stockTake')
            ->name('stock-takes.cancel');
        Route::get('transfers', [StockTransferController::class, 'index'])
            ->name('transfers.index');
        Route::post('transfers', [StockTransferController::class, 'store'])
            ->name('transfers.store');
        Route::get('low-stock', [LowStockController::class, 'index'])
            ->name('low-stock.index');
        Route::put('stock/{location}/thresholds', [LowStockController::class, 'update'])
            ->whereNumber('location')
            ->name('low-stock.update');
        Route::post('stock/{location}/movements', [StockController::class, 'store'])
            ->whereNumber('location')
            ->name('stock.movements.store');
    });
