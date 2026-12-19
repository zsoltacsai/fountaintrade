<?php

declare(strict_types=1);

use FountainTrade\ChannelsFeeds\Http\FeedController;
use Illuminate\Support\Facades\Route;

Route::get('feeds/channels/{token}.xml', FeedController::class)
    ->middleware('throttle:channels-feeds')
    ->name('channels.feeds.show');
