<?php

declare(strict_types=1);

use FountainTrade\Cash\Http\Controllers\CashController;
use FountainTrade\Cash\Http\Controllers\HelpController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'feature:cash-management.sessions', 'auth', 'verified', 'tenant', 'entitlement:cash-management,cash-management.sessions'])
    ->prefix('app/cash')
    ->name('cash.')
    ->group(function (): void {
        Route::get('/', [CashController::class, 'index'])
            ->name('index');
        Route::post('registers', [CashController::class, 'storeRegister'])
            ->name('registers.store');
        Route::post('open', [CashController::class, 'open'])
            ->name('open');
        Route::post('close', [CashController::class, 'close'])
            ->name('close');
        Route::post('movements', [CashController::class, 'storeMovement'])
            ->name('movements.store');
        Route::get('help', [HelpController::class, 'show'])
            ->name('help');
    });
