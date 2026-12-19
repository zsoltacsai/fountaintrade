<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsPrestaShop\Providers;

use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\ChannelsPrestaShop\PrestaShopConnector;
use Illuminate\Support\ServiceProvider;

final class ChannelsPrestaShopServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PrestaShopConnector::class);
    }

    public function boot(): void
    {
        $this->callAfterResolving(ConnectorRegistry::class, function (ConnectorRegistry $registry): void {
            $registry->register(PrestaShopConnector::KEY, $this->app->make(PrestaShopConnector::class));
        });
    }
}
