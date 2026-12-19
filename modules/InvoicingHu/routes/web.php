<?php

declare(strict_types=1);

use FountainTrade\InvoicingHu\Http\Controllers\ExchangeRateController;
use FountainTrade\InvoicingHu\Http\Controllers\IncomingInvoicesController;
use FountainTrade\InvoicingHu\Http\Controllers\NavKeysController;
use FountainTrade\InvoicingHu\Http\Controllers\NavProductionApprovalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant', 'feature:invoicing-hu.nav-reporting', 'throttle:invoicing-hu-nav-keys'])
    ->prefix('app/invoicing/hu/nav-keys')
    ->name('invoicing.hu.nav-keys.')
    ->group(function (): void {
        Route::get('/', [NavKeysController::class, 'show'])->name('show');
        Route::post('production-approval', [NavProductionApprovalController::class, 'approve'])->name('production-approval.approve');
        Route::post('production-approval/revoke', [NavProductionApprovalController::class, 'revoke'])->name('production-approval.revoke');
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

Route::middleware(['web', 'auth', 'verified', 'tenant', 'feature:invoicing-hu.incoming-invoices'])
    ->prefix('app/invoicing/hu/incoming-invoices')
    ->name('invoicing.hu.incoming.')
    ->group(function (): void {
        Route::get('/', [IncomingInvoicesController::class, 'index'])->name('index');
        Route::get('sync', [IncomingInvoicesController::class, 'status'])->name('status');
        Route::post('sync', [IncomingInvoicesController::class, 'sync'])->middleware('throttle:invoicing-hu-incoming-sync')->name('sync');
        Route::get('{incomingInvoice}', [IncomingInvoicesController::class, 'show'])->whereNumber('incomingInvoice')->name('show');
    });
