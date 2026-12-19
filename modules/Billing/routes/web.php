<?php

declare(strict_types=1);

use FountainTrade\Billing\Http\Controllers\Admin\CouponController;
use FountainTrade\Billing\Http\Controllers\Admin\InvoiceExportController;
use FountainTrade\Billing\Http\Controllers\Admin\PaymentController;
use FountainTrade\Billing\Http\Controllers\Admin\PriceController;
use FountainTrade\Billing\Http\Controllers\Admin\SubscriptionController;
use FountainTrade\Billing\Http\Controllers\CheckoutController;
use FountainTrade\Billing\Http\Controllers\InvoiceListController;
use FountainTrade\Billing\Http\Controllers\PlanSelectorController;
use FountainTrade\Billing\Http\Controllers\RedeemCouponController;
use FountainTrade\Billing\Http\Controllers\ReferralController;
use FountainTrade\Billing\Http\Controllers\SubscriptionChangeController;
use FountainTrade\Billing\Http\Controllers\SubscriptionOverviewController;
use FountainTrade\Billing\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('billing/webhooks/{provider}', WebhookController::class)
    ->middleware(['feature:billing.checkout', 'throttle:billing-webhooks'])
    ->where('provider', '[a-z0-9_-]{1,32}')
    ->name('billing.webhooks.receive');

Route::middleware(['web', 'feature:billing.subscriptions', 'auth', 'verified', 'tenant'])
    ->prefix('app/billing')
    ->name('billing.')
    ->group(function (): void {
        Route::get('/', SubscriptionOverviewController::class)->name('overview');
        Route::get('plans', [PlanSelectorController::class, 'show'])->name('plans');
        Route::post('quote', [PlanSelectorController::class, 'quote'])
            ->middleware('throttle:api')
            ->name('quote');
        Route::post('checkout', [CheckoutController::class, 'store'])
            ->middleware(['feature:billing.checkout', 'throttle:billing-checkout'])
            ->name('checkout.store');
        Route::post('cancellation', [SubscriptionChangeController::class, 'cancel'])
            ->middleware('throttle:billing-checkout')
            ->name('cancellation.store');
        Route::delete('cancellation', [SubscriptionChangeController::class, 'withdraw'])
            ->middleware('throttle:billing-checkout')
            ->name('cancellation.destroy');
        Route::middleware(['feature:billing.checkout', 'throttle:billing-checkout'])->group(function (): void {
            Route::post('change', [SubscriptionChangeController::class, 'upgrade'])->name('change.store');
            Route::post('portal', [SubscriptionChangeController::class, 'portal'])->name('portal.store');
        });
        Route::middleware('feature:billing.platform-invoicing')->group(function (): void {
            Route::get('invoices', [InvoiceListController::class, 'index'])->name('invoices.index');
            Route::get('invoices/{invoice}/pdf', [InvoiceListController::class, 'pdf'])
                ->where('invoice', '[0-9a-z]{26}')
                ->middleware('throttle:api')
                ->name('invoices.pdf');
        });
        Route::middleware('feature:billing.referrals')->group(function (): void {
            Route::get('referrals', [ReferralController::class, 'show'])->name('referrals.show');
            Route::post('referrals', [ReferralController::class, 'store'])
                ->middleware('throttle:billing-coupons')
                ->name('referrals.store');
        });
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
        Route::get('invoices/export', InvoiceExportController::class)
            ->middleware(['feature:billing.platform-invoicing', 'throttle:api'])
            ->name('invoices.export');
        Route::post('prices', [PriceController::class, 'store'])
            ->middleware('throttle:api')
            ->name('prices.store');
        Route::middleware('feature:billing.price-activation')->group(function (): void {
            Route::post('prices/{version}/activate', [PriceController::class, 'activate'])
                ->whereNumber('version')
                ->middleware('throttle:api')
                ->name('prices.activate');
            Route::post('prices/{version}/discard', [PriceController::class, 'discard'])
                ->whereNumber('version')
                ->middleware('throttle:api')
                ->name('prices.discard');
        });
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
        Route::middleware('feature:billing.checkout')->group(function (): void {
            Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::post('payments/events/{event}/reprocess', [PaymentController::class, 'reprocess'])
                ->whereNumber('event')
                ->middleware('throttle:api')
                ->name('payments.reprocess');
        });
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
