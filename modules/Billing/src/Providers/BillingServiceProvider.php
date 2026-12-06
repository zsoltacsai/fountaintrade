<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Providers;

use FountainTrade\Billing\Contracts\SubscriptionAdministration;
use FountainTrade\Billing\Contracts\SubscriptionSummary;
use FountainTrade\Billing\Events\SubscriptionCanceled;
use FountainTrade\Billing\Events\SubscriptionGranted;
use FountainTrade\Billing\Listeners\RecordBillingAudit;
use FountainTrade\Billing\Subscriptions\EloquentSubscriptionSummary;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SubscriptionAdministration::class, SubscriptionManager::class);
        $this->app->scoped(SubscriptionSummary::class, EloquentSubscriptionSummary::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'billing');

        Event::listen([
            SubscriptionGranted::class,
            SubscriptionCanceled::class,
        ], RecordBillingAudit::class);
    }
}
