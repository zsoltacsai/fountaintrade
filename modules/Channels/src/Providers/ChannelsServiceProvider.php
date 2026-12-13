<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Providers;

use FountainTrade\Channels\Contracts\ConnectionDirectory;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundTargets;
use FountainTrade\Channels\Events\ConnectionChanged;
use FountainTrade\Channels\Http\ChannelsErrorRenderer;
use FountainTrade\Channels\Listeners\RecordChannelsAudit;
use FountainTrade\Channels\Security\HostResolver;
use FountainTrade\Channels\Security\SafeOutboundUrl;
use FountainTrade\Channels\Security\SystemHostResolver;
use FountainTrade\Channels\Services\ChannelsDataPurger;
use FountainTrade\Channels\Services\EloquentConnectionDirectory;
use FountainTrade\Channels\Services\InMemoryConnectorRegistry;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class ChannelsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ConnectorRegistry::class, InMemoryConnectorRegistry::class);
        $this->app->bind(HostResolver::class, SystemHostResolver::class);
        $this->app->bind(OutboundTargets::class, SafeOutboundUrl::class);
        $this->app->singleton(ConnectionDirectory::class, EloquentConnectionDirectory::class);
        $this->app->tag([ChannelsDataPurger::class], TenantDataPurger::TAG);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'channels');

        Event::listen(ConnectionChanged::class, RecordChannelsAudit::class);

        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                $handler->renderable(fn (InvalidChannelOperation $exception, Request $request) => $this->app->make(ChannelsErrorRenderer::class)->render($exception, $request));
            }
        });
    }
}
