<?php

declare(strict_types=1);

use FountainTrade\InvoicingHu\Http\Controllers\ExchangeRateController;
use FountainTrade\InvoicingHu\Http\Controllers\NavKeysController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant', 'feature:invoicing-hu.nav-reporting', 'throttle:invoicing-hu-nav-keys'])
    ->prefix('app/invoicing/hu/nav-keys')
    ->name('invoicing.hu.nav-keys.')
    ->group(function (): void {
        Route::get('/', [NavKeysController::class, 'show'])->name('show');
        Route::post('{environment}', [NavKeysController::class, 'submit'])->name('submit');
        Route::post('{environment}/verify', [NavKeysController::class, 'verify'])->name('verify');
        Route::post('{environment}/discard', [NavKeysController::class, 'discard'])->name('discard');
        Route::post('{environment}/revoke', [NavKeysController::class, 'revoke'])->name('revoke');
    });

Route::middleware(['web', 'auth', 'verified', 'tenant', 'feature:invoicing-hu.foreign-currency'])
    ->prefix('app/invoicing/hu/exchange-rate')
    ->name('invoicing.hu.exchange-rate.')
    ->group(function (): void {
        Route::get('/', [ExchangeRateController::class, 'show'])->name('show');
        Route::put('/', [ExchangeRateController::class, 'declare'])->name('declare');
        Route::delete('/', [ExchangeRateController::class, 'revoke'])->name('revoke');
    });
