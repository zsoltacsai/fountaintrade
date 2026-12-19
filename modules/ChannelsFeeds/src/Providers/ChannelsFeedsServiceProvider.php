<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ChannelsFeedsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');

        RateLimiter::for('channels-feeds', static fn (Request $request): array => [
            Limit::perMinute(120)->by('ip:'.$request->ip()),
            Limit::perMinute(30)->by('token:'.hash('sha256', (string) $request->route('token'))),
        ]);
    }
}
