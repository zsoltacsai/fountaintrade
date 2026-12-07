<?php

declare(strict_types=1);

use FountainTrade\Pos\Http\Controllers\DailyClosingController;
use FountainTrade\Pos\Http\Controllers\HelpController;
use FountainTrade\Pos\Http\Controllers\ReceiptController;
use FountainTrade\Pos\Http\Controllers\ReturnController;
use FountainTrade\Pos\Http\Controllers\SaleController;
use FountainTrade\Pos\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant'])
    ->prefix('app/pos')
    ->name('pos.')
    ->group(function (): void {
        Route::get('/', [SaleController::class, 'index'])
            ->name('index');
        Route::post('/', [SaleController::class, 'store'])
            ->name('store');
        Route::get('sales/{sale}', [SaleController::class, 'show'])
            ->whereNumber('sale')
            ->name('sales.show');
        Route::get('sales/{sale}/receipt', [ReceiptController::class, 'print'])
            ->whereNumber('sale')
            ->name('sales.receipt');
        Route::post('sales/{sale}/returns', [ReturnController::class, 'store'])
            ->whereNumber('sale')
            ->name('returns.store');
        Route::post('sales/{sale}/storno', [ReturnController::class, 'storno'])
            ->whereNumber('sale')
            ->name('returns.storno');
        Route::get('closings', [DailyClosingController::class, 'index'])
            ->name('closings.index');
        Route::post('closings', [DailyClosingController::class, 'store'])
            ->name('closings.store');
        Route::get('closings/{closing}', [DailyClosingController::class, 'show'])
            ->whereNumber('closing')
            ->name('closings.show');
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::get('help', [HelpController::class, 'show'])
            ->name('help');
    });

Route::middleware(['web', 'throttle:receipt'])
    ->get('receipt/{token}', [ReceiptController::class, 'show'])
    ->name('pos.receipt.public');
