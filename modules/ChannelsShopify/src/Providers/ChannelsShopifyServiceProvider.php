<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsShopify\Providers;

use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\ChannelsShopify\ShopifyConnector;
use Illuminate\Support\ServiceProvider;

final class ChannelsShopifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ShopifyConnector::class);
    }

    public function boot(): void
    {
        $this->callAfterResolving(ConnectorRegistry::class, function (ConnectorRegistry $registry): void {
            $registry->register(ShopifyConnector::KEY, $this->app->make(ShopifyConnector::class));
        });
    }
}
