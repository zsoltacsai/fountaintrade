<?php

declare(strict_types=1);

use FountainTrade\Pos\Http\Controllers\ConflictController;
use FountainTrade\Pos\Http\Controllers\CustomerLookupController;
use FountainTrade\Pos\Http\Controllers\DailyClosingController;
use FountainTrade\Pos\Http\Controllers\DeviceController;
use FountainTrade\Pos\Http\Controllers\HelpController;
use FountainTrade\Pos\Http\Controllers\ReceiptController;
use FountainTrade\Pos\Http\Controllers\ReceiptEmailController;
use FountainTrade\Pos\Http\Controllers\ReturnController;
use FountainTrade\Pos\Http\Controllers\SaleController;
use FountainTrade\Pos\Http\Controllers\SaleLookupController;
use FountainTrade\Pos\Http\Controllers\SettingsController;
use FountainTrade\Pos\Http\Controllers\TerminalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant', 'entitlement:pos'])
    ->prefix('app/pos')
    ->name('pos.')
    ->group(function (): void {
        Route::get('/', [SaleController::class, 'index'])
            ->name('index');
        Route::post('/', [SaleController::class, 'store'])
            ->name('store');
        Route::middleware(['feature:pos.barcode-sale', 'throttle:pos-lookup'])->group(function (): void {
            Route::get('products/barcode', [SaleLookupController::class, 'barcode'])
                ->name('products.barcode');
            Route::get('products/search', [SaleLookupController::class, 'search'])
                ->name('products.search');
            Route::post('quote', [SaleLookupController::class, 'quote'])
                ->name('quote');
        });
        Route::get('customers/search', [CustomerLookupController::class, 'search'])
            ->middleware(['feature:pos.customer-search', 'throttle:pos-lookup'])
            ->name('customers.search');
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
        Route::post('sales/{sale}/receipt-email', [ReceiptEmailController::class, 'store'])
            ->middleware(['feature:pos.receipt-email', 'throttle:pos-receipt-email'])
            ->whereNumber('sale')
            ->name('sales.receipt-email');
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

        Route::middleware('feature:pos.offline')->group(function (): void {
            Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
            Route::post('devices', [DeviceController::class, 'store'])->name('devices.store');
            Route::post('devices/{device}/pairing-code', [DeviceController::class, 'pairingCode'])
                ->whereNumber('device')
                ->name('devices.pairing-code');
            Route::delete('devices/{device}', [DeviceController::class, 'revoke'])
                ->whereNumber('device')
                ->name('devices.revoke');
            Route::get('conflicts', [ConflictController::class, 'index'])->name('conflicts.index');
            Route::post('conflicts/{conflict}/accept', [ConflictController::class, 'accept'])
                ->whereNumber('conflict')
                ->name('conflicts.accept');
            Route::post('conflicts/{conflict}/reject', [ConflictController::class, 'reject'])
                ->whereNumber('conflict')
                ->name('conflicts.reject');
        });
    });

Route::middleware(['web', 'throttle:receipt'])
    ->get('receipt/{token}', [ReceiptController::class, 'show'])
    ->name('pos.receipt.public');

Route::middleware('web')
    ->prefix('pos-terminal')
    ->name('pos.terminal.')
    ->group(function (): void {
        Route::get('/', [TerminalController::class, 'shell'])->name('shell');
        Route::get('display', [TerminalController::class, 'shell'])->name('display');
        Route::get('manifest.webmanifest', [TerminalController::class, 'manifest'])->name('manifest');
        Route::get('sw.js', [TerminalController::class, 'serviceWorker'])->name('sw');
    });
