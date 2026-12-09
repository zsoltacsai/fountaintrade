<?php

declare(strict_types=1);

use FountainTrade\Reports\Http\Controllers\HelpController;
use FountainTrade\Reports\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant'])
    ->prefix('app/reports')
    ->name('reports.')
    ->group(function (): void {
        Route::get('/', [ReportController::class, 'index'])
            ->middleware('heavy')
            ->name('index');
        Route::get('export/{report}', [ReportController::class, 'export'])
            ->middleware('heavy')
            ->whereIn('report', ['sales', 'purchases', 'stock'])
            ->name('export');
        Route::get('help', [HelpController::class, 'show'])
            ->name('help');
    });
