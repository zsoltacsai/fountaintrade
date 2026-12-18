<?php

declare(strict_types=1);

use FountainTrade\InvoicingOwn\Http\Controllers\OwnBrandingController;
use FountainTrade\InvoicingOwn\Http\Controllers\OwnExportController;
use FountainTrade\InvoicingOwn\Http\Controllers\OwnGuideController;
use FountainTrade\InvoicingOwn\Http\Controllers\OwnInvoicerController;
use FountainTrade\InvoicingOwn\Http\Controllers\OwnPreviewController;
use FountainTrade\InvoicingOwn\Http\Controllers\OwnSeriesController;
use FountainTrade\InvoicingOwn\Http\Controllers\OwnTaxReportController;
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
        Route::get('guide', [OwnGuideController::class, 'download'])->name('guide.download');
    });

Route::middleware(['web', 'auth', 'verified', 'tenant', 'throttle:invoicing-own-export'])
    ->prefix('app/invoicing/own/exports')
    ->name('invoicing.own.exports.')
    ->group(function (): void {
        Route::get('/', [OwnExportController::class, 'index'])->name('index');
        Route::post('/', [OwnExportController::class, 'store'])->name('store');
        Route::get('{export}', [OwnExportController::class, 'show'])->whereNumber('export')->name('show');
        Route::get('{export}/download', [OwnExportController::class, 'download'])->whereNumber('export')->name('download');
    });

Route::middleware(['web', 'auth', 'verified', 'tenant', 'throttle:invoicing-own-manage'])
    ->prefix('app/invoicing')
    ->name('invoicing.own.reports.')
    ->group(function (): void {
        Route::post('{invoice}/tax-report/retry', [OwnTaxReportController::class, 'retry'])->whereNumber('invoice')->name('retry');
    });
