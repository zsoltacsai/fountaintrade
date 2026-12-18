<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsAllegro\Providers;

use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\ChannelsAllegro\AllegroConnector;
use Illuminate\Support\ServiceProvider;

final class ChannelsAllegroServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AllegroConnector::class);
    }

    public function boot(): void
    {
        $this->callAfterResolving(ConnectorRegistry::class, function (ConnectorRegistry $registry): void {
            $registry->register(AllegroConnector::KEY, $this->app->make(AllegroConnector::class));
        });
    }
}
