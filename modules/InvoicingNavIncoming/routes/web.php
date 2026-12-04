<?php

declare(strict_types=1);

use FountainTrade\InvoicingNavIncoming\Http\Controllers\NavIncomingSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant'])
    ->prefix('app/invoicing/nav-incoming')
    ->name('invoicing.nav-incoming.')
    ->group(function (): void {
        Route::get('settings', [NavIncomingSettingsController::class, 'settings'])->name('settings');
        Route::put('settings', [NavIncomingSettingsController::class, 'save'])->name('settings.save');
        Route::post('settings/test-connection', [NavIncomingSettingsController::class, 'testConnection'])
            ->middleware('throttle:nav-sandbox')
            ->name('settings.test-connection');
    });
