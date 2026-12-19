<?php

declare(strict_types=1);

use FountainTrade\Channels\Http\Controllers\ChannelProductsController;
use FountainTrade\Channels\Http\Controllers\ConnectionController;
use FountainTrade\Channels\Http\Controllers\HelpController;
use FountainTrade\Channels\Http\Controllers\InboundWebhookController;
use FountainTrade\Channels\Http\Controllers\OrderController;
use FountainTrade\Channels\Http\Controllers\OutboundController;
use FountainTrade\Channels\Http\Controllers\OverviewController;
use FountainTrade\Channels\Http\Controllers\PairingCallbackController;
use FountainTrade\Channels\Http\Controllers\PairingLinkController;
use FountainTrade\Channels\Http\Controllers\ProductLinkController;
use FountainTrade\Channels\Http\Controllers\PublishController;
use FountainTrade\Channels\Http\Controllers\PublishRulesController;
use FountainTrade\Channels\Http\Controllers\SyncMonitorController;
use FountainTrade\Channels\Http\Controllers\WizardController;
use Illuminate\Support\Facades\Route;

Route::post('api/channels/v1/hooks/{webhookKey}', InboundWebhookController::class)
    ->middleware('throttle:channels-webhooks')
    ->name('channels.hooks.receive');

Route::post('api/channels/v1/pairing/authorize-callback', PairingCallbackController::class)
    ->middleware('throttle:channels-pairing')
    ->name('channels.pairing.callback');

Route::middleware(['web', 'feature:channels.connections', 'auth', 'verified', 'tenant', 'entitlement:channels'])
    ->prefix('app/channels')
    ->name('channels.')
    ->group(function (): void {
        Route::get('/', [OverviewController::class, 'show'])
            ->name('index');
        Route::get('help', [HelpController::class, 'show'])
            ->name('help');
        Route::get('products', [ChannelProductsController::class, 'index'])
            ->name('products.index');
        Route::get('connections', [ConnectionController::class, 'index'])
            ->name('connections.index');
        Route::get('connections/create', [ConnectionController::class, 'create'])
            ->name('connections.create');
        Route::post('connections', [ConnectionController::class, 'store'])
            ->middleware('password.confirm')
            ->name('connections.store');
        Route::get('connections/{connection}', [ConnectionController::class, 'show'])
            ->whereNumber('connection')
            ->name('connections.show');
        Route::post('connections/{connection}/pair', [ConnectionController::class, 'pair'])
            ->whereNumber('connection')
            ->middleware('password.confirm')
            ->name('connections.pair');
        Route::post('connections/{connection}/pairing-link', PairingLinkController::class)
            ->whereNumber('connection')
            ->middleware('password.confirm')
            ->name('connections.pairing-link');
        Route::post('connections/{connection}/verify', [ConnectionController::class, 'verify'])
            ->whereNumber('connection')
            ->name('connections.verify');
        Route::post('connections/{connection}/confirm', [ConnectionController::class, 'confirm'])
            ->whereNumber('connection')
            ->middleware('password.confirm')
            ->name('connections.confirm');
        Route::post('connections/{connection}/pause', [ConnectionController::class, 'pause'])
            ->whereNumber('connection')
            ->name('connections.pause');
        Route::post('connections/{connection}/resume', [ConnectionController::class, 'resume'])
            ->whereNumber('connection')
            ->name('connections.resume');
        Route::post('connections/{connection}/webhooks/rotate', [ConnectionController::class, 'rotateWebhooks'])
            ->whereNumber('connection')
            ->middleware('password.confirm')
            ->name('connections.webhooks.rotate');
        Route::post('connections/{connection}/revoke', [ConnectionController::class, 'revoke'])
            ->whereNumber('connection')
            ->middleware('password.confirm')
            ->name('connections.revoke');

        Route::prefix('orders')->middleware('feature:channels.orders')->name('orders.')->group(function (): void {
            Route::get('/', [OrderController::class, 'index'])->name('index');
            Route::post('approve', [OrderController::class, 'approveMany'])->name('approve-many');
            Route::get('{order}', [OrderController::class, 'show'])->whereNumber('order')->name('show');
            Route::post('{order}/approve', [OrderController::class, 'approve'])->whereNumber('order')->name('approve');
            Route::post('{order}/reject', [OrderController::class, 'reject'])->whereNumber('order')->name('reject');
            Route::post('{order}/customer', [OrderController::class, 'linkCustomer'])->whereNumber('order')->middleware('feature:channels.order-documents')->name('customer');
            Route::post('{order}/invoice-draft', [OrderController::class, 'createInvoiceDraft'])->whereNumber('order')->middleware('feature:channels.order-documents')->name('invoice-draft');
        });

        Route::prefix('connections/{connection}')->whereNumber('connection')->group(function (): void {
            Route::get('links', [ProductLinkController::class, 'index'])->name('links.index');
            Route::get('links/products', [ProductLinkController::class, 'search'])->name('links.search');
            Route::post('links/exclude', [ProductLinkController::class, 'exclude'])->name('links.exclude');
            Route::delete('links/{link}', [ProductLinkController::class, 'destroy'])->whereNumber('link')->name('links.destroy');
            Route::get('publish/products', [PublishController::class, 'candidates'])->middleware('feature:channels.product-publish')->name('publish.candidates');
            Route::post('publish', [PublishController::class, 'store'])->middleware('feature:channels.product-publish')->name('publish.store');
            Route::middleware('feature:channels.product-publish')->prefix('publish')->name('publish.')->group(function (): void {
                Route::get('rules', [PublishRulesController::class, 'show'])->name('show');
                Route::post('selection', [PublishRulesController::class, 'apply'])->name('selection');
                Route::post('selection/filter', [PublishRulesController::class, 'applyToFilter'])->name('selection.filter');
                Route::post('scope', [PublishRulesController::class, 'scope'])->name('scope');
                Route::post('auto', [PublishRulesController::class, 'auto'])->name('auto');
                Route::post('start', [PublishRulesController::class, 'start'])->name('start');
            });
            Route::get('outbound', [OutboundController::class, 'show'])->middleware('feature:channels.stock-sync')->name('outbound.show');
            Route::put('outbound', [OutboundController::class, 'update'])->middleware('feature:channels.stock-sync')->name('outbound.update');
            Route::post('outbound/live', [OutboundController::class, 'live'])->middleware(['feature:channels.stock-sync', 'password.confirm'])->name('outbound.live');
            Route::get('sync', [SyncMonitorController::class, 'show'])->name('sync.show');
            Route::get('sync/failures', [SyncMonitorController::class, 'failures'])->name('sync.failures');
            Route::post('sync/reconcile', [SyncMonitorController::class, 'reconcile'])->name('sync.reconcile');
            Route::post('sync/failures/retry', [SyncMonitorController::class, 'retryAll'])->name('sync.retry-all');
            Route::post('sync/failures/{item}/retry', [SyncMonitorController::class, 'retry'])->whereNumber('item')->name('sync.retry');
            Route::post('sync/failures/{item}/exclude', [SyncMonitorController::class, 'exclude'])->whereNumber('item')->name('sync.exclude');
            Route::get('wizard', [WizardController::class, 'show'])->name('wizard.show');
            Route::post('wizard/start', [WizardController::class, 'start'])->name('wizard.start');
            Route::post('wizard/{run}/resume', [WizardController::class, 'resume'])->whereNumber('run')->name('wizard.resume');
            Route::post('wizard/{run}/cancel', [WizardController::class, 'cancel'])->whereNumber('run')->name('wizard.cancel');
            Route::post('wizard/{run}/close', [WizardController::class, 'close'])->whereNumber('run')->name('wizard.close');
            Route::post('wizard/{run}/approve', [WizardController::class, 'approve'])->whereNumber('run')->name('wizard.approve');
            Route::post('wizard/{run}/candidates/{candidate}/link', [WizardController::class, 'link'])->whereNumber(['run', 'candidate'])->name('wizard.link');
            Route::post('wizard/{run}/candidates/{candidate}/dismiss', [WizardController::class, 'dismiss'])->whereNumber(['run', 'candidate'])->name('wizard.dismiss');
        });
    });
