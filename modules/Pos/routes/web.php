<?php

declare(strict_types=1);

use FountainTrade\Pos\Http\Controllers\HelpController;
use FountainTrade\Pos\Http\Controllers\SaleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant'])
    ->prefix('app/pos')
    ->name('pos.')
    ->group(function (): void {
        Route::get('/', [SaleController::class, 'index'])
            ->name('index');
        Route::post('/', [SaleController::class, 'store'])
            ->name('store');
        Route::get('help', [HelpController::class, 'show'])
            ->name('help');
    });
