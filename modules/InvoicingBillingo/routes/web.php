<?php

declare(strict_types=1);

use FountainTrade\InvoicingBillingo\Http\Controllers\BillingoConfigurationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant'])
    ->prefix('app/invoicing/billingo')
    ->name('invoicing.billingo.')
    ->group(function (): void {
        Route::get('settings', [BillingoConfigurationController::class, 'settings'])->name('settings');
        Route::put('settings', [BillingoConfigurationController::class, 'saveSettings'])->name('settings.save');
    });
