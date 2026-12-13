<?php

declare(strict_types=1);

use FountainTrade\Manufacturing\Http\Controllers\BomController;
use FountainTrade\Manufacturing\Http\Controllers\HelpController;
use FountainTrade\Manufacturing\Http\Controllers\OrderController;
use FountainTrade\Manufacturing\Http\Controllers\OverviewController;
use FountainTrade\Manufacturing\Http\Controllers\ReportController;
use FountainTrade\Manufacturing\Http\Controllers\RoutingController;
use FountainTrade\Manufacturing\Http\Controllers\SettingsController;
use FountainTrade\Manufacturing\Http\Controllers\ShortageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'feature:manufacturing.boms', 'auth', 'verified', 'tenant', 'entitlement:manufacturing'])
    ->prefix('app/manufacturing')
    ->name('manufacturing.')
    ->group(function (): void {
        Route::get('/', [OverviewController::class, 'show'])
            ->name('index');
        Route::get('settings', [SettingsController::class, 'edit'])
            ->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])
            ->name('settings.update');
        Route::get('help', [HelpController::class, 'show'])
            ->name('help');
        Route::get('boms', [BomController::class, 'index'])
            ->name('boms.index');
        Route::get('boms/create', [BomController::class, 'create'])
            ->name('boms.create');
        Route::get('boms/where-used', [BomController::class, 'whereUsed'])
            ->name('boms.where-used');
        Route::post('boms', [BomController::class, 'store'])
            ->name('boms.store');
        Route::get('boms/{bom}', [BomController::class, 'show'])
            ->whereNumber('bom')
            ->name('boms.show');
        Route::put('boms/{bom}', [BomController::class, 'update'])
            ->whereNumber('bom')
            ->name('boms.update');
        Route::get('boms/{bom}/cost', [BomController::class, 'cost'])
            ->whereNumber('bom')
            ->middleware('feature:manufacturing.costing')
            ->name('boms.cost');
        Route::get('boms/{bom}/operations', [RoutingController::class, 'bomOperations'])
            ->whereNumber('bom')
            ->middleware('feature:manufacturing.routing')
            ->name('boms.operations.index');
        Route::put('boms/{bom}/operations', [RoutingController::class, 'replaceBomOperations'])
            ->whereNumber('bom')
            ->middleware('feature:manufacturing.routing')
            ->name('boms.operations.update');
        Route::post('boms/{bom}/versions', [BomController::class, 'newVersion'])
            ->whereNumber('bom')
            ->name('boms.versions.store');
        Route::post('boms/{bom}/activate', [BomController::class, 'activate'])
            ->whereNumber('bom')
            ->name('boms.activate');
        Route::post('boms/{bom}/archive', [BomController::class, 'archive'])
            ->whereNumber('bom')
            ->name('boms.archive');
        Route::delete('boms/{bom}', [BomController::class, 'destroy'])
            ->whereNumber('bom')
            ->name('boms.destroy');
    });

Route::middleware(['web', 'feature:manufacturing.orders', 'auth', 'verified', 'tenant', 'entitlement:manufacturing'])
    ->prefix('app/manufacturing')
    ->name('manufacturing.')
    ->group(function (): void {
        Route::get('orders', [OrderController::class, 'index'])
            ->name('orders.index');
        Route::get('shortages', [ShortageController::class, 'index'])
            ->middleware('feature:manufacturing.purchase-suggestions')
            ->name('shortages.index');
        Route::get('shortages/export', [ShortageController::class, 'export'])
            ->middleware('feature:manufacturing.purchase-suggestions')
            ->name('shortages.export');
        Route::get('reports', [ReportController::class, 'index'])
            ->name('reports.index');
        Route::get('reports/{report}', [ReportController::class, 'show'])
            ->where('report', ReportController::KEYS)
            ->name('reports.show');
        Route::get('reports/{report}/export', [ReportController::class, 'export'])
            ->where('report', ReportController::KEYS)
            ->name('reports.export');
        Route::middleware('feature:manufacturing.routing')->group(function (): void {
            Route::post('orders/{order}/operations/{operation}/start', [RoutingController::class, 'start'])
                ->whereNumber('order')
                ->whereNumber('operation')
                ->name('orders.operations.start');
            Route::post('orders/{order}/operations/{operation}/finish', [RoutingController::class, 'finish'])
                ->whereNumber('order')
                ->whereNumber('operation')
                ->name('orders.operations.finish');
            Route::post('orders/{order}/quality-checks', [RoutingController::class, 'qualityCheck'])
                ->whereNumber('order')
                ->name('orders.quality-checks.store');
        });
        Route::get('orders/create', [OrderController::class, 'create'])
            ->name('orders.create');
        Route::post('orders', [OrderController::class, 'store'])
            ->name('orders.store');
        Route::get('orders/{order}', [OrderController::class, 'show'])
            ->whereNumber('order')
            ->name('orders.show');
        Route::put('orders/{order}', [OrderController::class, 'update'])
            ->whereNumber('order')
            ->name('orders.update');
        Route::post('orders/{order}/release', [OrderController::class, 'release'])
            ->whereNumber('order')
            ->name('orders.release');
        Route::get('orders/assemble', [OrderController::class, 'assembleCreate'])
            ->name('orders.assemble.create');
        Route::post('orders/assemble', [OrderController::class, 'assemble'])
            ->name('orders.assemble');
        Route::post('orders/{order}/start', [OrderController::class, 'start'])
            ->whereNumber('order')
            ->name('orders.start');
        Route::post('orders/{order}/complete', [OrderController::class, 'complete'])
            ->whereNumber('order')
            ->name('orders.complete');
        Route::post('orders/{order}/completions/{completion}/reverse', [OrderController::class, 'reverse'])
            ->whereNumber('order')
            ->whereNumber('completion')
            ->name('orders.reverse');
        Route::post('orders/{order}/close', [OrderController::class, 'close'])
            ->whereNumber('order')
            ->name('orders.close');
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])
            ->whereNumber('order')
            ->name('orders.cancel');
    });
