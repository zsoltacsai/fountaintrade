<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Providers;

use FountainTrade\ChannelsFeeds\Http\FeedErrorRenderer;
use FountainTrade\ChannelsFeeds\InvalidFeedOperation;
use FountainTrade\ChannelsFeeds\Services\FeedBrandNames;
use FountainTrade\ChannelsFeeds\Services\FeedChannelStatusSource;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ChannelsFeedsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(FeedBrandNames::class);
        $this->app->tag([FeedChannelStatusSource::class], 'channels.product-status-sources');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'channels-feeds');

        RateLimiter::for('channels-feeds', static fn (Request $request): array => [
            Limit::perMinute(120)->by('ip:'.$request->ip()),
            Limit::perMinute(30)->by('token:'.hash('sha256', (string) $request->route('token'))),
        ]);

        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                $handler->renderable(fn (InvalidFeedOperation $exception, Request $request) => $this->app->make(FeedErrorRenderer::class)->render($exception, $request));
            }
        });
    }
}
