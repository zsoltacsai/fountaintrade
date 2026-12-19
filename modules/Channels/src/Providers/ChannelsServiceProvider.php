<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Providers;

use FountainTrade\Catalog\Events\ProductArchived;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Catalog\Events\ProductPriceChanged;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Channels\Console\DispatchOutboundCommand;
use FountainTrade\Channels\Console\DoctorCommand;
use FountainTrade\Channels\Console\MaintainInboundLogCommand;
use FountainTrade\Channels\Console\PauseConnectionCommand;
use FountainTrade\Channels\Console\PollOrdersCommand;
use FountainTrade\Channels\Console\PruneChannelsCommand;
use FountainTrade\Channels\Console\PruneWebhookSecretsCommand;
use FountainTrade\Channels\Console\ReconcileCommand;
use FountainTrade\Channels\Console\RehashBuyerEmailsCommand;
use FountainTrade\Channels\Console\ResumeConnectionCommand;
use FountainTrade\Channels\Console\SendConnectionAlertsCommand;
use FountainTrade\Channels\Contracts\ChannelHealth;
use FountainTrade\Channels\Contracts\ChannelOrderDirectory;
use FountainTrade\Channels\Contracts\ChannelOrderReportSource;
use FountainTrade\Channels\Contracts\ConnectionDirectory;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundTargets;
use FountainTrade\Channels\Events\ChannelOrderApproved;
use FountainTrade\Channels\Events\ChannelOrderRejected;
use FountainTrade\Channels\Events\ConnectionChanged;
use FountainTrade\Channels\Events\ProductLinksChanged;
use FountainTrade\Channels\Http\ChannelsErrorRenderer;
use FountainTrade\Channels\Import\ProductLinkReferenceGuard;
use FountainTrade\Channels\Listeners\AutoPublishProduct;
use FountainTrade\Channels\Listeners\ExcludeLinksOfRemovedProducts;
use FountainTrade\Channels\Listeners\MarkPriceForOutbound;
use FountainTrade\Channels\Listeners\MarkProductForPublish;
use FountainTrade\Channels\Listeners\MarkStockForOutbound;
use FountainTrade\Channels\Listeners\RecordChannelsAudit;
use FountainTrade\Channels\Privacy\ChannelOrderPersonalDataSource;
use FountainTrade\Channels\Privacy\ChannelsRetentionRules;
use FountainTrade\Channels\Privacy\ChannelsTenantData;
use FountainTrade\Channels\Privacy\ExpiredOrderAnonymizer;
use FountainTrade\Channels\Security\HostResolver;
use FountainTrade\Channels\Security\SafeOutboundUrl;
use FountainTrade\Channels\Security\SystemHostResolver;
use FountainTrade\Channels\Services\ChannelProducts;
use FountainTrade\Channels\Services\ChannelsDataPurger;
use FountainTrade\Channels\Services\EloquentChannelHealth;
use FountainTrade\Channels\Services\EloquentChannelOrderDirectory;
use FountainTrade\Channels\Services\EloquentChannelOrderReportSource;
use FountainTrade\Channels\Services\EloquentConnectionDirectory;
use FountainTrade\Channels\Services\InMemoryConnectorRegistry;
use FountainTrade\Channels\Services\OpenOrderDeductions;
use FountainTrade\Channels\Services\OrderDeductions;
use FountainTrade\Channels\Services\StoreChannelStatusSource;
use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\Inventory\Contracts\LocationReferenceGuard;
use FountainTrade\Inventory\Contracts\TableLocationReferenceGuard;
use FountainTrade\Inventory\Events\StockChanged;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ChannelsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/channels.php', 'channels');
        $this->app->scoped('channels.location-references', fn (): TableLocationReferenceGuard => new TableLocationReferenceGuard($this->app->make(TenantContext::class), ['channels_connections.fulfilment_location_id', 'channels_connection_locations.location_id']));
        $this->app->tag(['channels.location-references'], LocationReferenceGuard::TAG);
        $this->app->singleton(ConnectorRegistry::class, InMemoryConnectorRegistry::class);
        $this->app->tag([StoreChannelStatusSource::class], 'channels.product-status-sources');
        $this->app->when(ChannelProducts::class)->needs('$sources')->giveTagged('channels.product-status-sources');
        $this->app->bind(HostResolver::class, SystemHostResolver::class);
        $this->app->bind(OutboundTargets::class, SafeOutboundUrl::class);
        $this->app->bind(OpenOrderDeductions::class, OrderDeductions::class);
        $this->app->scoped(ConnectionDirectory::class, EloquentConnectionDirectory::class);
        $this->app->bind(ChannelHealth::class, EloquentChannelHealth::class);
        $this->app->scoped(ChannelOrderDirectory::class, EloquentChannelOrderDirectory::class);
        $this->app->scoped(ChannelOrderReportSource::class, EloquentChannelOrderReportSource::class);
        $this->app->tag([ChannelsDataPurger::class], TenantDataPurger::TAG);
        $this->app->tag([ChannelsRetentionRules::class], RetentionRuleSource::TAG);
        $this->app->tag([ExpiredOrderAnonymizer::class], ExpiredRecordAnonymizer::TAG);
        $this->app->tag([ChannelsTenantData::class], TenantPersonalDataSource::SOURCE_TAG);
        $this->app->tag([ChannelOrderPersonalDataSource::class], PersonalDataSource::TAG);
        $this->app->tag([ChannelsTenantData::class], TenantDataEraser::ERASER_TAG);
        $this->app->tag([ProductLinkReferenceGuard::class], ImportRevertGuard::TAG);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'channels');

        Event::listen(ConnectionChanged::class, RecordChannelsAudit::class);
        Event::listen(ProductLinksChanged::class, RecordChannelsAudit::class);
        Event::listen(ChannelOrderApproved::class, RecordChannelsAudit::class);
        Event::listen(ChannelOrderRejected::class, RecordChannelsAudit::class);
        Event::listen(StockChanged::class, MarkStockForOutbound::class);
        Event::listen(ProductPriceChanged::class, MarkPriceForOutbound::class);
        Event::listen(ProductUpdated::class, MarkProductForPublish::class);
        Event::listen(ProductCreated::class, AutoPublishProduct::class);
        Event::listen(ProductUpdated::class, AutoPublishProduct::class);
        Event::listen(ProductArchived::class, ExcludeLinksOfRemovedProducts::class);
        Event::listen(ProductDeleted::class, ExcludeLinksOfRemovedProducts::class);

        $this->commands([DispatchOutboundCommand::class, DoctorCommand::class, MaintainInboundLogCommand::class, PauseConnectionCommand::class, PollOrdersCommand::class, PruneChannelsCommand::class, ReconcileCommand::class, RehashBuyerEmailsCommand::class, PruneWebhookSecretsCommand::class, ResumeConnectionCommand::class, SendConnectionAlertsCommand::class]);

        RateLimiter::for('channels-pairing', static fn (Request $request): Limit => Limit::perMinute(5)->by('ip:'.$request->ip()));

        RateLimiter::for('channels-webhooks', static fn (Request $request): array => [
            Limit::perMinute(600)->by('ip:'.$request->ip()),
            Limit::perMinute(300)->by('key:'.hash('sha256', (string) $request->route('webhookKey'))),
        ]);

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(DispatchOutboundCommand::NAME)->everyMinute()->withoutOverlapping();
            $schedule->command(PollOrdersCommand::NAME)->everyMinute()->withoutOverlapping();
            $schedule->command(SendConnectionAlertsCommand::NAME)->everyTenMinutes()->withoutOverlapping();
            $schedule->command(ReconcileCommand::NAME)->dailyAt('02:30')->withoutOverlapping();
            $schedule->command(PruneChannelsCommand::NAME)->dailyAt('03:30')->withoutOverlapping();
            $schedule->command(PruneWebhookSecretsCommand::NAME)->hourly()->withoutOverlapping();
            $schedule->command(MaintainInboundLogCommand::NAME)->everyFiveMinutes()->withoutOverlapping();
        });

        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                $handler->renderable(fn (InvalidChannelOperation $exception, Request $request) => $this->app->make(ChannelsErrorRenderer::class)->render($exception, $request));
            }
        });
    }
}
