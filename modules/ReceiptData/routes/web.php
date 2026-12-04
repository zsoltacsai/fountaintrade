<?php

declare(strict_types=1);

use FountainTrade\ReceiptData\Http\Controllers\ReceiptDataSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'feature:receipt-data.enyugta', 'auth', 'verified', 'tenant'])
    ->prefix('app/receipt-data')
    ->name('receipt-data.')
    ->group(function (): void {
        Route::get('settings', [ReceiptDataSettingsController::class, 'settings'])->name('settings');
        Route::post('settings/test-connection', [ReceiptDataSettingsController::class, 'testConnection'])
            ->middleware('throttle:nav-sandbox')
            ->name('settings.test-connection');
        Route::post('settings/reference-data', [ReceiptDataSettingsController::class, 'referenceData'])
            ->middleware('throttle:nav-sandbox')
            ->name('settings.reference-data');
        Route::post('settings/vat-mappings', [ReceiptDataSettingsController::class, 'saveVatMapping'])
            ->middleware('throttle:nav-sandbox')
            ->name('settings.vat-mappings');
        Route::post('settings/register-software', [ReceiptDataSettingsController::class, 'registerSoftware'])
            ->middleware('throttle:nav-sandbox')
            ->name('settings.register-software');
    });
