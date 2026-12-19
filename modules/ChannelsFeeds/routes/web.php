<?php

declare(strict_types=1);

use FountainTrade\ChannelsFeeds\Http\FeedController;
use FountainTrade\ChannelsFeeds\Http\FeedProfileController;
use FountainTrade\ChannelsFeeds\Http\FeedPromotionController;
use FountainTrade\ChannelsFeeds\Http\FeedSelectionController;
use FountainTrade\ChannelsFeeds\Http\StockFeedController;
use Illuminate\Support\Facades\Route;

Route::get('feeds/channels/{token}.xml', FeedController::class)
    ->defaults('extension', 'xml')
    ->middleware('throttle:channels-feeds')
    ->name('channels.feeds.show');

Route::get('feeds/channels/{token}/stock.xml', StockFeedController::class)
    ->middleware('throttle:channels-feeds')
    ->name('channels.feeds.stock');

Route::get('feeds/channels/{token}.csv', FeedController::class)
    ->defaults('extension', 'csv')
    ->middleware('throttle:channels-feeds')
    ->name('channels.feeds.show_csv');

Route::middleware(['web', 'feature:channels.feeds', 'auth', 'verified', 'tenant', 'entitlement:channels'])
    ->prefix('app/channels/feeds')
    ->name('channels.feeds.')
    ->group(function (): void {
        Route::get('/', [FeedProfileController::class, 'index'])
            ->name('index');
        Route::post('/', [FeedProfileController::class, 'store'])
            ->middleware('password.confirm')
            ->name('store');
        Route::post('{profile}/rotate', [FeedProfileController::class, 'rotate'])
            ->whereNumber('profile')
            ->middleware('password.confirm')
            ->name('rotate');
        Route::post('{profile}/enable', [FeedProfileController::class, 'enable'])
            ->whereNumber('profile')
            ->name('enable');
        Route::post('{profile}/disable', [FeedProfileController::class, 'disable'])
            ->whereNumber('profile')
            ->name('disable');
        Route::get('{profile}/products', [FeedSelectionController::class, 'index'])
            ->whereNumber('profile')
            ->name('products');
        Route::post('{profile}/selection', [FeedSelectionController::class, 'apply'])
            ->whereNumber('profile')
            ->name('selection');
        Route::post('{profile}/selection/filter', [FeedSelectionController::class, 'applyToFilter'])
            ->whereNumber('profile')
            ->name('selection.filter');
        Route::post('{profile}/scope', [FeedSelectionController::class, 'scope'])
            ->whereNumber('profile')
            ->name('scope');
        Route::post('promotions/{product}', [FeedPromotionController::class, 'store'])
            ->whereNumber('product')
            ->name('promotions.store');
        Route::delete('promotions/{product}', [FeedPromotionController::class, 'destroy'])
            ->whereNumber('product')
            ->name('promotions.destroy');
        Route::delete('{profile}', [FeedProfileController::class, 'destroy'])
            ->whereNumber('profile')
            ->middleware('password.confirm')
            ->name('destroy');
    });
