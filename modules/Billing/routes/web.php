<?php

declare(strict_types=1);

use FountainTrade\Billing\Http\Controllers\Admin\CouponController;
use FountainTrade\Billing\Http\Controllers\Admin\PriceController;
use FountainTrade\Billing\Http\Controllers\Admin\SubscriptionController;
use FountainTrade\Billing\Http\Controllers\PlanSelectorController;
use FountainTrade\Billing\Http\Controllers\RedeemCouponController;
use FountainTrade\Billing\Http\Controllers\SubscriptionOverviewController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'feature:billing.subscriptions', 'auth', 'verified', 'tenant'])
    ->prefix('app/billing')
    ->name('billing.')
    ->group(function (): void {
        Route::get('/', SubscriptionOverviewController::class)->name('overview');
        Route::get('plans', [PlanSelectorController::class, 'show'])->name('plans');
        Route::post('quote', [PlanSelectorController::class, 'quote'])
            ->middleware('throttle:api')
            ->name('quote');
        Route::post('redeem', RedeemCouponController::class)
            ->middleware(['feature:billing.coupons', 'throttle:billing-coupons'])
            ->name('redeem');
    });

Route::middleware(['web', 'feature:billing.subscriptions', 'auth', 'verified', 'platform', 'platform.2fa'])
    ->prefix('admin/billing')
    ->name('admin.billing.')
    ->group(function (): void {
        Route::get('/', [SubscriptionController::class, 'index'])->name('index');
        Route::get('prices', [PriceController::class, 'index'])->name('prices.index');
        Route::post('prices', [PriceController::class, 'store'])
            ->middleware('throttle:api')
            ->name('prices.store');
        Route::middleware('feature:billing.coupons')->group(function (): void {
            Route::get('coupons', [CouponController::class, 'index'])->name('coupons.index');
            Route::post('coupons', [CouponController::class, 'store'])->middleware('throttle:api')->name('coupons.store');
            Route::get('coupons/{coupon}', [CouponController::class, 'show'])->whereNumber('coupon')->name('coupons.show');
            Route::post('coupons/{coupon}/deactivate', [CouponController::class, 'deactivate'])->whereNumber('coupon')->middleware('throttle:api')->name('coupons.deactivate');
            Route::post('coupon-codes/{code}/revoke', [CouponController::class, 'revokeCode'])->whereNumber('code')->middleware('throttle:api')->name('coupons.revoke');
            Route::post('settings/friend-registration', [CouponController::class, 'friendRegistration'])->middleware('throttle:api')->name('settings.friend');
        });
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
        Route::middleware('feature:billing.enforcement')->group(function (): void {
            Route::post('tenants/{tenant}/suspend', [SubscriptionController::class, 'suspend'])
                ->whereNumber('tenant')
                ->middleware('throttle:api')
                ->name('suspend');
            Route::post('tenants/{tenant}/reactivate', [SubscriptionController::class, 'reactivate'])
                ->whereNumber('tenant')
                ->middleware('throttle:api')
                ->name('reactivate');
        });
    });
