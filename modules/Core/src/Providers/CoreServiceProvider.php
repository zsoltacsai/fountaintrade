<?php

declare(strict_types=1);

namespace FountainTrade\Core\Providers;

use FountainTrade\Core\Console\Commands\DisableFeatureFlag;
use FountainTrade\Core\Console\Commands\EnableFeatureFlag;
use FountainTrade\Core\Console\Commands\ListFeatureFlags;
use FountainTrade\Core\Console\Commands\PurgeFeatureFlags;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Events\FeatureFlagChanged;
use FountainTrade\Core\Features\FeatureCatalog;
use FountainTrade\Core\Features\FeatureFlagService;
use FountainTrade\Core\Features\FeatureValueRepository;
use FountainTrade\Core\Http\Middleware\EnsureFeatureIsActive;
use FountainTrade\Core\Listeners\LogFeatureFlagChange;
use FountainTrade\Core\Tenancy\CurrentTenantContext;
use FountainTrade\Core\Tenancy\TenantQueuePropagator;
use Illuminate\Cache\CacheManager;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Queue;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/features.php', 'features');

        $this->app->scoped(CurrentTenantContext::class);
        $this->app->bindIf(TenantContext::class, fn (): TenantContext => $this->app->make(CurrentTenantContext::class));
        $this->app->bindIf(ManagesTenantContext::class, fn (): ManagesTenantContext => $this->app->make(CurrentTenantContext::class));
        $this->app->singleton(TenantQueuePropagator::class);
        $this->app->singleton(FeatureCatalog::class);

        $this->app->scoped(FeatureValueRepository::class, function (): FeatureValueRepository {
            $store = config('features.cache_store');

            return new FeatureValueRepository(
                database: $this->app->make(DatabaseManager::class)->connection(),
                cache: $this->app->make(CacheManager::class)->store(is_string($store) ? $store : null),
                ttl: max(1, (int) (is_numeric($ttl = config('features.cache_ttl')) ? $ttl : 300)),
                prefix: is_string($prefix = config('features.cache_prefix')) ? $prefix : 'core:features:',
            );
        });

        $this->app->scoped(FeatureFlagService::class);
        $this->app->alias(FeatureFlagService::class, FeatureFlags::class);
        $this->app->alias(FeatureFlagService::class, ManagesFeatureFlags::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');

        Event::listen(FeatureFlagChanged::class, LogFeatureFlagChange::class);

        $this->app->make(Router::class)->aliasMiddleware(EnsureFeatureIsActive::ALIAS, EnsureFeatureIsActive::class);

        $this->app->make(HttpKernel::class)->addToMiddlewarePriorityBefore(AuthenticatesRequests::class, EnsureFeatureIsActive::class);

        ScheduledEvent::macro('whenFeatureActive', function (string $flag): ScheduledEvent {
            return $this->when(static fn (): bool => app(FeatureFlags::class)->active($flag, FeatureContext::platform()));
        });

        ScheduledEvent::macro('forTenant', function (int|string $tenantId): ScheduledEvent {
            return $this
                ->before(static function () use ($tenantId): void {
                    app(CurrentTenantContext::class)->push($tenantId);
                })
                ->after(static function (): void {
                    app(CurrentTenantContext::class)->pop();
                });
        });

        $this->registerQueueTenantPropagation();

        if ($this->app->runningInConsole()) {
            $this->commands([
                ListFeatureFlags::class,
                EnableFeatureFlag::class,
                DisableFeatureFlag::class,
                PurgeFeatureFlags::class,
            ]);
        }
    }

    private function registerQueueTenantPropagation(): void
    {
        $app = $this->app;

        Queue::createPayloadUsing(static fn (?string $connection, ?string $queue, array $payload): array => $app->make(TenantQueuePropagator::class)->payload($connection, $queue, $payload));

        Event::listen(JobProcessing::class, static function (JobProcessing $event) use ($app): void {
            $app->make(TenantQueuePropagator::class)->beforeJob($event);
        });

        Event::listen(JobAttempted::class, static function (JobAttempted $event) use ($app): void {
            $app->make(TenantQueuePropagator::class)->afterJob($event);
        });
    }
}
