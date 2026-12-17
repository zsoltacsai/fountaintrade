<?php

declare(strict_types=1);

use FountainTrade\Invoicing\Http\Controllers\HelpController;
use FountainTrade\Invoicing\Http\Controllers\InvoiceController;
use FountainTrade\Invoicing\Http\Controllers\InvoiceDeliveryController;
use FountainTrade\Invoicing\Http\Controllers\LegacyProviderOverrideController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant'])
    ->prefix('app/invoicing')
    ->name('invoicing.')
    ->group(function (): void {
        Route::get('/', [InvoiceController::class, 'index'])
            ->name('index');
        Route::get('provider', [InvoiceController::class, 'providerSettings'])
            ->name('provider');
        Route::put('provider', [InvoiceController::class, 'selectProvider'])
            ->name('provider.select');
        Route::get('{invoice}/pdf', [InvoiceController::class, 'pdf'])
            ->whereNumber('invoice')
            ->name('pdf');
        Route::get('{invoice}/deliveries', [InvoiceDeliveryController::class, 'index'])
            ->whereNumber('invoice')
            ->name('deliveries.index');
        Route::post('{invoice}/deliveries', [InvoiceDeliveryController::class, 'store'])
            ->whereNumber('invoice')
            ->middleware('throttle:invoicing-delivery')
            ->name('deliveries.store');
        Route::post('{invoice}/deliveries/{delivery}/resend', [InvoiceDeliveryController::class, 'resend'])
            ->whereNumber(['invoice', 'delivery'])
            ->middleware('throttle:invoicing-delivery')
            ->name('deliveries.resend');
        Route::post('/', [InvoiceController::class, 'store'])
            ->name('store');
        Route::post('{invoice}/issue', [InvoiceController::class, 'issue'])
            ->whereNumber('invoice')
            ->middleware('throttle:invoicing-provider-calls')
            ->name('issue');
        Route::post('{invoice}/reconcile', [InvoiceController::class, 'reconcile'])
            ->whereNumber('invoice')
            ->middleware('throttle:invoicing-provider-calls')
            ->name('reconcile');
        Route::post('{invoice}/modifications', [InvoiceController::class, 'modification'])
            ->whereNumber('invoice')
            ->middleware('throttle:invoicing-provider-calls')
            ->name('modification');
        Route::post('{invoice}/storno', [InvoiceController::class, 'storno'])
            ->whereNumber('invoice')
            ->middleware('throttle:invoicing-provider-calls')
            ->name('storno');
        Route::put('{invoice}', [InvoiceController::class, 'update'])
            ->whereNumber('invoice')
            ->name('update');
        Route::delete('{invoice}', [InvoiceController::class, 'destroy'])
            ->whereNumber('invoice')
            ->name('destroy');
        Route::get('help', [HelpController::class, 'show'])
            ->name('help');
    });

Route::middleware(['web', 'auth', 'verified', 'platform', 'platform.2fa'])
    ->prefix('admin/invoicing')
    ->name('invoicing.admin.')
    ->group(function (): void {
        Route::put('legacy-providers', [LegacyProviderOverrideController::class, 'grant'])
            ->name('legacy-providers.grant');
        Route::delete('legacy-providers', [LegacyProviderOverrideController::class, 'revoke'])
            ->name('legacy-providers.revoke');
    });
