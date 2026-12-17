<?php

declare(strict_types=1);

use FountainTrade\InvoicingBillingo\Http\Controllers\BillingoConfigurationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant', 'feature:invoicing-billingo.provider', 'invoicing.provider-visible:billingo'])
    ->prefix('app/invoicing/billingo')
    ->name('invoicing.billingo.')
    ->group(function (): void {
        Route::get('settings', [BillingoConfigurationController::class, 'settings'])->name('settings');
        Route::get('catalog', [BillingoConfigurationController::class, 'catalog'])->middleware('throttle:invoicing-billingo-api')->name('catalog');
        Route::put('settings', [BillingoConfigurationController::class, 'saveSettings'])->name('settings.save');
        Route::post('settings/verify-seller', [BillingoConfigurationController::class, 'verifySeller'])->middleware('throttle:invoicing-billingo-api')->name('settings.verify-seller');
        Route::get('vat-mappings', [BillingoConfigurationController::class, 'vatMappings'])->name('vat-mappings');
        Route::post('vat-mappings', [BillingoConfigurationController::class, 'saveVatMapping'])->name('vat-mappings.create');
        Route::delete('vat-mappings/{vatRateCode}', [BillingoConfigurationController::class, 'deleteVatMapping'])
            ->where('vatRateCode', '[A-Za-z0-9._-]{1,64}')
            ->name('vat-mappings.delete');
        Route::get('partners/{invoiceId}', [BillingoConfigurationController::class, 'partner'])->name('partners.show');
        Route::put('partners/{invoiceId}', [BillingoConfigurationController::class, 'savePartner'])->name('partners.save');
        Route::delete('partners/{invoiceId}', [BillingoConfigurationController::class, 'deletePartner'])->name('partners.delete');
    });
