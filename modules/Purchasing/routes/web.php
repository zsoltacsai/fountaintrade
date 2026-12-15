<?php

declare(strict_types=1);

use FountainTrade\Purchasing\Http\Controllers\HelpController;
use FountainTrade\Purchasing\Http\Controllers\LastPriceController;
use FountainTrade\Purchasing\Http\Controllers\OrderController;
use FountainTrade\Purchasing\Http\Controllers\PurchasingController;
use FountainTrade\Purchasing\Http\Controllers\ReceiptReversalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant', 'entitlement:purchasing'])
    ->prefix('app/purchasing')
    ->name('purchasing.')
    ->group(function (): void {
        Route::get('/', [PurchasingController::class, 'index'])
            ->name('index');
        Route::post('suppliers', [PurchasingController::class, 'storeSupplier'])
            ->name('suppliers.store');
        Route::put('suppliers/{supplier}', [PurchasingController::class, 'updateSupplier'])
            ->whereNumber('supplier')
            ->name('suppliers.update');
        Route::delete('suppliers/{supplier}', [PurchasingController::class, 'destroySupplier'])
            ->whereNumber('supplier')
            ->name('suppliers.destroy');
        Route::post('receipts', [PurchasingController::class, 'storeReceipt'])
            ->name('receipts.store');
        Route::post('receipts/{receipt}/reverse', ReceiptReversalController::class)
            ->whereNumber('receipt')
            ->name('receipts.reverse');
        Route::get('help', [HelpController::class, 'show'])
            ->name('help');
    });

Route::middleware(['web', 'feature:purchasing.orders', 'auth', 'verified', 'tenant', 'entitlement:purchasing,purchasing.orders'])
    ->prefix('app/purchasing/orders')
    ->name('purchasing.orders.')
    ->group(function (): void {
        Route::get('/', [OrderController::class, 'index'])
            ->name('index');
        Route::get('last-price', LastPriceController::class)
            ->name('last-price');
        Route::post('/', [OrderController::class, 'store'])
            ->name('store');
        Route::put('{order}', [OrderController::class, 'update'])
            ->whereNumber('order')
            ->name('update');
        Route::post('{order}/place', [OrderController::class, 'place'])
            ->whereNumber('order')
            ->name('place');
        Route::post('{order}/cancel', [OrderController::class, 'cancel'])
            ->whereNumber('order')
            ->name('cancel');
        Route::post('{order}/close-short', [OrderController::class, 'closeShort'])
            ->whereNumber('order')
            ->name('close-short');
        Route::post('{order}/receipts', [OrderController::class, 'receive'])
            ->whereNumber('order')
            ->name('receive');
    });
