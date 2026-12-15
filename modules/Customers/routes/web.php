<?php

declare(strict_types=1);

use FountainTrade\Customers\Http\Controllers\CustomerController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant', 'entitlement:customers'])
    ->prefix('app/customers')
    ->name('customers.')
    ->group(function (): void {
        Route::get('/', [CustomerController::class, 'index'])
            ->name('index');
        Route::post('/', [CustomerController::class, 'store'])
            ->name('store');
        Route::put('{customer}', [CustomerController::class, 'update'])
            ->whereNumber('customer')
            ->name('update');
        Route::delete('{customer}', [CustomerController::class, 'destroy'])
            ->whereNumber('customer')
            ->name('destroy');
    });
