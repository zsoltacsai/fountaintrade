<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Providers;

use FountainTrade\Billing\Console\CheckBillingConfiguration;
use FountainTrade\Billing\Console\CreditReferralReward;
use FountainTrade\Billing\Console\ExportInvoices;
use FountainTrade\Billing\Console\GrantPriceLock;
use FountainTrade\Billing\Console\RedispatchInvoices;
use FountainTrade\Billing\Console\ReleasePriceLock;
use FountainTrade\Billing\Console\ReviewReferrals;
use FountainTrade\Billing\Console\RunLifecycle;
use FountainTrade\Billing\Console\RunPayments;
use FountainTrade\Billing\Console\RunPriceChange;
use FountainTrade\Billing\Console\SchedulePriceChange;
use FountainTrade\Billing\Console\SeedPriceList;
use FountainTrade\Billing\Console\SetGuaranteeWindow;
use FountainTrade\Billing\Console\SweepWebhooks;
use FountainTrade\Billing\Contracts\CouponRedemption;
use FountainTrade\Billing\Contracts\PublicPriceCatalog;
use FountainTrade\Billing\Contracts\SubscriptionAdministration;
use FountainTrade\Billing\Contracts\SubscriptionSummary;
use FountainTrade\Billing\Coupons\CouponRedeemer;
use FountainTrade\Billing\Events\BillingAuditEvent;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Invoices\ManualInvoiceIssuer;
use FountainTrade\Billing\Invoices\PlatformInvoiceIssuer;
use FountainTrade\Billing\Lifecycle\BannerData;
use FountainTrade\Billing\Lifecycle\BillingDataPurger;
use FountainTrade\Billing\Listeners\RecordBillingAudit;
use FountainTrade\Billing\Listeners\SendLifecycleNotice;
use FountainTrade\Billing\Listeners\StartTrialOnTenantCreated;
use FountainTrade\Billing\Payments\FakePaymentProvider;
use FountainTrade\Billing\PriceChange\PriceChangeFlag;
use FountainTrade\Billing\Prices\EloquentPublicPriceCatalog;
use FountainTrade\Billing\Privacy\BillingTenantData;
use FountainTrade\Billing\Subscriptions\EloquentSubscriptionSummary;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\Core\Events\TenantCreated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/billing.php', 'billing');

        $this->app->scoped(SubscriptionManager::class);
        $this->app->scoped(SubscriptionAdministration::class, SubscriptionManager::class);
        $this->app->scoped(SubscriptionSummary::class, EloquentSubscriptionSummary::class);
        $this->app->scoped(PublicPriceCatalog::class, EloquentPublicPriceCatalog::class);
        $this->app->scoped(CouponRedemption::class, CouponRedeemer::class);
        $this->app->singleton(FakePaymentProvider::class);
        $this->app->singleton(PlatformInvoiceIssuer::class, ManualInvoiceIssuer::class);
        $this->app->singleton(BillingDataPurger::class);
        $this->app->tag([BillingDataPurger::class], TenantDataPurger::TAG);
        $this->app->singleton(BillingTenantData::class);
        $this->app->tag([BillingTenantData::class], TenantDataEraser::ERASER_TAG);

        $this->registerDeployStep($this->app->make(ConfigRepository::class), SeedPriceList::NAME);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'billing');

        Event::listen(BillingAuditEvent::class, RecordBillingAudit::class);
        Event::listen(SubscriptionLifecycleEvent::class, SendLifecycleNotice::class);
        Event::listen(TenantCreated::class, StartTrialOnTenantCreated::class);

        Inertia::share('billing_banner', static fn (): ?array => app(BannerData::class)->current());

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(RunLifecycle::NAME)
                ->hourly()
                ->withoutOverlapping()
                ->when(static function (): bool {
                    $features = app(FeatureFlags::class);

                    foreach (RunLifecycle::FLAGS as $flag) {
                        if ($features->active($flag, FeatureContext::platform())) {
                            return true;
                        }
                    }

                    return false;
                });
        });

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(RunPayments::NAME)
                ->dailyAt('03:20')
                ->withoutOverlapping()
                ->when(static fn (): bool => app(FeatureFlags::class)->active(RunPayments::FLAG, FeatureContext::platform()));
        });

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(SweepWebhooks::NAME)
                ->everyTenMinutes()
                ->withoutOverlapping()
                ->when(static fn (): bool => app(FeatureFlags::class)->active(RunPayments::FLAG, FeatureContext::platform()));
        });

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(RunPriceChange::NAME)
                ->hourly()
                ->withoutOverlapping()
                ->onOneServer()
                ->when(static fn (): bool => app(PriceChangeFlag::class)->enabled());
        });

        RateLimiter::for('billing-webhooks', static fn (Request $request): Limit => Limit::perMinute(600)->by('ip:'.$request->ip()));

        RateLimiter::for('billing-checkout', static fn (Request $request): array => [
            Limit::perMinute(10)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(60)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('billing-coupons', static fn (Request $request): array => [
            Limit::perMinute(5)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(20)->by('ip:'.$request->ip()),
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([SeedPriceList::class, RunLifecycle::class, RunPayments::class, SweepWebhooks::class, CheckBillingConfiguration::class, ExportInvoices::class, RedispatchInvoices::class, GrantPriceLock::class, ReleasePriceLock::class, ReviewReferrals::class, CreditReferralReward::class, SetGuaranteeWindow::class, SchedulePriceChange::class, RunPriceChange::class]);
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
