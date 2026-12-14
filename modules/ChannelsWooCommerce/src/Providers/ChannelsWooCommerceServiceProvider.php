<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce\Providers;

use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\ChannelsWooCommerce\WooCommerceConnector;
use Illuminate\Support\ServiceProvider;

final class ChannelsWooCommerceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(WooCommerceConnector::class);
    }

    public function boot(): void
    {
        $this->callAfterResolving(ConnectorRegistry::class, function (ConnectorRegistry $registry): void {
            $registry->register(WooCommerceConnector::KEY, $this->app->make(WooCommerceConnector::class));
        });
    }
}
