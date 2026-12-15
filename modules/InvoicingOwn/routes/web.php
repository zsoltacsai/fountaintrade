<?php

declare(strict_types=1);

use FountainTrade\InvoicingOwn\Http\Controllers\OwnBrandingController;
use FountainTrade\InvoicingOwn\Http\Controllers\OwnInvoicerController;
use FountainTrade\InvoicingOwn\Http\Controllers\OwnPreviewController;
use FountainTrade\InvoicingOwn\Http\Controllers\OwnSeriesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant', 'feature:invoicing-own.provider', 'throttle:invoicing-own-manage'])
    ->prefix('app/invoicing/own')
    ->name('invoicing.own.')
    ->group(function (): void {
        Route::get('/', [OwnInvoicerController::class, 'show'])->name('show');
        Route::post('activate', [OwnInvoicerController::class, 'activate'])->name('activate');
        Route::post('deactivate', [OwnInvoicerController::class, 'deactivate'])->name('deactivate');
        Route::post('series', [OwnSeriesController::class, 'store'])->name('series.store');
        Route::post('series/{series}/close', [OwnSeriesController::class, 'close'])->whereNumber('series')->name('series.close');
        Route::put('branding', [OwnBrandingController::class, 'update'])->name('branding.update');
        Route::post('branding/logo', [OwnBrandingController::class, 'storeLogo'])->name('branding.logo.store');
        Route::delete('branding/logo', [OwnBrandingController::class, 'destroyLogo'])->name('branding.logo.destroy');
        Route::get('branding/logo', [OwnBrandingController::class, 'showLogo'])->name('branding.logo.show');
    });

Route::middleware(['web', 'auth', 'verified', 'tenant', 'feature:invoicing-own.provider', 'throttle:invoicing-own-preview'])
    ->prefix('app/invoicing/own')
    ->name('invoicing.own.')
    ->group(function (): void {
        Route::get('preview/{invoice}', [OwnPreviewController::class, 'show'])->whereNumber('invoice')->name('preview');
    });
