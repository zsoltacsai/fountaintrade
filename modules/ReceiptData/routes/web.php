<?php

declare(strict_types=1);

use FountainTrade\ReceiptData\Http\Controllers\ReceiptDataSettingsController;
use FountainTrade\ReceiptData\Http\Controllers\ReceiptDataSubmissionController;
use FountainTrade\ReceiptData\Http\Controllers\ReceiptProductionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'feature:receipt-data.enyugta', 'auth', 'verified', 'tenant', 'entitlement:receipt-data'])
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
        Route::delete('settings/vat-mappings/{mapping}', [ReceiptDataSettingsController::class, 'deleteVatMapping'])
            ->whereNumber('mapping')
            ->middleware('throttle:nav-sandbox')
            ->name('settings.vat-mappings.delete');
        Route::post('settings/register-software', [ReceiptDataSettingsController::class, 'registerSoftware'])
            ->middleware('throttle:nav-sandbox')
            ->name('settings.register-software');
        Route::middleware('throttle:receipt-data-production')
            ->prefix('production')
            ->name('production.')
            ->group(function (): void {
                Route::post('approval', [ReceiptProductionController::class, 'approve'])->name('approval.approve');
                Route::post('approval/revoke', [ReceiptProductionController::class, 'revokeApproval'])->name('approval.revoke');
                Route::post('credentials', [ReceiptProductionController::class, 'saveCredentials'])->name('credentials.save');
                Route::post('credentials/revoke', [ReceiptProductionController::class, 'revokeCredentials'])->name('credentials.revoke');
            });
    });

Route::middleware(['web', 'feature:receipt-data.enyugta', 'feature:receipt-data.enyugta-submission', 'auth', 'verified', 'tenant', 'entitlement:receipt-data'])
    ->prefix('app/receipt-data/submissions')
    ->name('receipt-data.submissions.')
    ->group(function (): void {
        Route::post('/', [ReceiptDataSubmissionController::class, 'store'])
            ->middleware('throttle:nav-sandbox')
            ->name('store');
        Route::post('{submission}/retry', [ReceiptDataSubmissionController::class, 'retry'])
            ->whereNumber('submission')
            ->middleware('throttle:nav-sandbox')
            ->name('retry');
    });
