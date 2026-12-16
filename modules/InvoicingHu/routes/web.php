<?php

declare(strict_types=1);

use FountainTrade\InvoicingHu\Http\Controllers\NavKeysController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant', 'feature:invoicing-hu.nav-reporting', 'throttle:invoicing-hu-nav-keys'])
    ->prefix('app/invoicing/hu/nav-keys')
    ->name('invoicing.hu.nav-keys.')
    ->group(function (): void {
        Route::get('/', [NavKeysController::class, 'show'])->name('show');
        Route::post('{environment}', [NavKeysController::class, 'submit'])->whereIn('environment', ['test', 'production'])->name('submit');
        Route::post('{environment}/verify', [NavKeysController::class, 'verify'])->whereIn('environment', ['test', 'production'])->name('verify');
        Route::post('{environment}/discard', [NavKeysController::class, 'discard'])->whereIn('environment', ['test', 'production'])->name('discard');
    });
