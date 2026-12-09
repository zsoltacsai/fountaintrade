<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use LoadTest\Http\FeedController;
use LoadTest\Http\MarketplaceSyncController;
use LoadTest\Http\ProductSearchController;
use LoadTest\Http\ReportController;
use LoadTest\Http\ResolveTenant;
use LoadTest\Http\SaleController;
use LoadTest\Http\TenantController;

Route::prefix('loadtest')->name('loadtest.')->group(function (): void {
    Route::get('tenants', TenantController::class)->name('tenants');

    Route::middleware(ResolveTenant::class)->group(function (): void {
        Route::get('products/search', ProductSearchController::class)->name('products.search');
        Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
        Route::post('sales', [SaleController::class, 'store'])->name('sales.store');
        Route::get('reports/daily', [ReportController::class, 'daily'])->name('reports.daily');
        Route::post('feeds/generate', FeedController::class)->middleware('heavy')->name('feeds.generate');
        Route::post('marketplace/sync', MarketplaceSyncController::class)->name('marketplace.sync');
        Route::get('reports/monthly', [ReportController::class, 'monthly'])->name('reports.monthly');
    });
});
