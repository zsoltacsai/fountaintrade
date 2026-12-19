<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Providers;

use FountainTrade\Core\Contracts\Features\FeatureChangeGuard;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\Invoicing\Contracts\Country\AuthorityHealth;
use FountainTrade\Invoicing\Contracts\Country\ExchangeRateResolver;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\InvoicingHu\Console\ImportExchangeRatesCommand;
use FountainTrade\InvoicingHu\Console\MeasureNavCommand;
use FountainTrade\InvoicingHu\Console\NavStatusCommand;
use FountainTrade\InvoicingHu\Console\ProbeNavCommand;
use FountainTrade\InvoicingHu\Console\PruneIncomingInvoicesCommand;
use FountainTrade\InvoicingHu\Console\SyncIncomingInvoicesCommand;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateImporter;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateSettings;
use FountainTrade\InvoicingHu\ExchangeRates\ForeignCurrencyRules;
use FountainTrade\InvoicingHu\ExchangeRates\HungarianExchangeRateResolver;
use FountainTrade\InvoicingHu\Keys\NavKeyManager;
use FountainTrade\InvoicingHu\Keys\NavProductionApprovals;
use FountainTrade\InvoicingHu\Keys\NavProductionFlagGuard;
use FountainTrade\InvoicingHu\Keys\NavProductionWork;
use FountainTrade\InvoicingHu\Lifecycle\ExchangeRateSettingPurger;
use FountainTrade\InvoicingHu\Lifecycle\IncomingInvoicePurger;
use FountainTrade\InvoicingHu\Lifecycle\NavPendingCredentialPurger;
use FountainTrade\InvoicingHu\Lifecycle\NavProductionApprovalPurger;
use FountainTrade\InvoicingHu\Nav\NavAuthorityHealth;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Nav\NavSoftware;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;
use FountainTrade\InvoicingHu\Profile\HungarianIssuanceAdvisor;
use FountainTrade\InvoicingHu\Reporting\NavInvoiceReporter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class InvoicingHuServiceProvider extends ServiceProvider
{
    public const string PROFILE_BINDING = 'invoicing-hu.profile';

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing-hu.php', 'invoicing-hu');
        $this->app->scoped(self::PROFILE_BINDING, static fn (Application $app): HungarianInvoiceProfile => new HungarianInvoiceProfile(
            $app->make(FeatureFlags::class),
            static fn (): NavInvoiceReporter => $app->make(NavInvoiceReporter::class),
            static fn (): ForeignCurrencyRules => $app->make(ForeignCurrencyRules::class),
        ));
        $this->app->scoped(HungarianInvoiceProfile::class, static fn (Application $app): HungarianInvoiceProfile => $app->make(self::PROFILE_BINDING));
        $this->app->scoped(ForeignCurrencyRules::class);
        $this->app->scoped(ExchangeRateSettings::class);
        $this->app->scoped(ExchangeRateResolver::class, HungarianExchangeRateResolver::class);
        $this->app->bind(ExchangeRateImporter::class);
        $this->app->scoped(HungarianIssuanceAdvisor::class);
        $this->app->bind(NavSoftware::class, static fn (): NavSoftware => NavSoftware::fromConfig());
        $this->app->scoped(NavClient::class);
        $this->app->bind(AuthorityHealth::class, NavAuthorityHealth::class);
        $this->app->scoped(NavInvoiceReporter::class);
        $this->app->scoped(NavKeyManager::class);
        $this->app->scoped(NavProductionApprovals::class);
        $this->app->bind(NavProductionWork::class);
        $this->app->tag([NavProductionFlagGuard::class], FeatureChangeGuard::TAG);
        $this->app->tag([NavPendingCredentialPurger::class, NavProductionApprovalPurger::class, ExchangeRateSettingPurger::class, IncomingInvoicePurger::class], TenantDataPurger::TAG);

        if (config('invoicing-hu.profile_enabled') === true) {
            $this->app->tag([self::PROFILE_BINDING], InvoiceCountryProfile::TAG);
        }
    }

    public function boot(): void
    {
        RateLimiter::for('invoicing-hu-nav-keys', static fn (Request $request): array => [
            Limit::perMinute(6)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(30)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('invoicing-hu-incoming-sync', static fn (Request $request): array => [
            Limit::perMinute(3)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perHour(12)->by('ip:'.$request->ip()),
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([ProbeNavCommand::class, MeasureNavCommand::class, NavStatusCommand::class, ImportExchangeRatesCommand::class, SyncIncomingInvoicesCommand::class, PruneIncomingInvoicesCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            if (config('invoicing-hu.exchange_rates.import_enabled') === true) {
                $schedule->command('ft:invoicing-hu:import-rates')->dailyAt('17:30')->timezone('Europe/Budapest')->withoutOverlapping()->onOneServer();
            }

            $schedule->command(SyncIncomingInvoicesCommand::NAME)->dailyAt('03:30')->timezone('Europe/Budapest')->withoutOverlapping()->onOneServer();
            $schedule->command(PruneIncomingInvoicesCommand::NAME)->dailyAt('04:30')->timezone('Europe/Budapest')->withoutOverlapping()->onOneServer();
        });

        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'invoicing-hu');
    }
}
