<?php

declare(strict_types=1);

use FountainTrade\Billing\Http\Controllers\Admin\SubscriptionController;
use FountainTrade\Billing\Http\Controllers\SubscriptionOverviewController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'feature:billing.subscriptions', 'auth', 'verified', 'tenant'])
    ->prefix('app/billing')
    ->name('billing.')
    ->group(function (): void {
        Route::get('/', SubscriptionOverviewController::class)->name('overview');
    });

Route::middleware(['web', 'feature:billing.subscriptions', 'auth', 'verified', 'platform', 'platform.2fa'])
    ->prefix('admin/billing')
    ->name('admin.billing.')
    ->group(function (): void {
        Route::get('/', [SubscriptionController::class, 'index'])->name('index');
        Route::get('tenants/{tenant}', [SubscriptionController::class, 'show'])
            ->whereNumber('tenant')
            ->name('show');
        Route::post('tenants/{tenant}/comped', [SubscriptionController::class, 'grant'])
            ->whereNumber('tenant')
            ->middleware('throttle:api')
            ->name('grant');
        Route::post('tenants/{tenant}/cancel', [SubscriptionController::class, 'cancel'])
            ->whereNumber('tenant')
            ->middleware('throttle:api')
            ->name('cancel');
    });
