<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Providers;

use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Services\InMemoryConnectorRegistry;
use Illuminate\Support\ServiceProvider;

final class ChannelsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ConnectorRegistry::class, InMemoryConnectorRegistry::class);
    }
}
