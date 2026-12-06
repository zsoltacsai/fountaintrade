<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Providers;

use FountainTrade\Billing\Console\SeedPriceList;
use FountainTrade\Billing\Contracts\CouponRedemption;
use FountainTrade\Billing\Contracts\PublicPriceCatalog;
use FountainTrade\Billing\Contracts\SubscriptionAdministration;
use FountainTrade\Billing\Contracts\SubscriptionSummary;
use FountainTrade\Billing\Coupons\CouponRedeemer;
use FountainTrade\Billing\Events\BillingAuditEvent;
use FountainTrade\Billing\Listeners\RecordBillingAudit;
use FountainTrade\Billing\Prices\EloquentPublicPriceCatalog;
use FountainTrade\Billing\Subscriptions\EloquentSubscriptionSummary;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SubscriptionAdministration::class, SubscriptionManager::class);
        $this->app->scoped(SubscriptionSummary::class, EloquentSubscriptionSummary::class);
        $this->app->scoped(PublicPriceCatalog::class, EloquentPublicPriceCatalog::class);
        $this->app->scoped(CouponRedemption::class, CouponRedeemer::class);

        $this->registerDeployStep($this->app->make(ConfigRepository::class), SeedPriceList::NAME);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'billing');

        Event::listen(BillingAuditEvent::class, RecordBillingAudit::class);

        RateLimiter::for('billing-coupons', static fn (Request $request): array => [
            Limit::perMinute(5)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(20)->by('ip:'.$request->ip()),
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([SeedPriceList::class]);
        }
    }

    private function registerDeployStep(ConfigRepository $config, string $command): void
    {
        $commands = $config->get('deploy.expand_commands', []);

        if (is_array($commands) && ! in_array($command, $commands, true)) {
            $config->set('deploy.expand_commands', [...$commands, $command]);
        }
    }
}
