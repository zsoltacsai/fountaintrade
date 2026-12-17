<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Providers;

use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\InvoicingHu\Console\MeasureNavCommand;
use FountainTrade\InvoicingHu\Console\NavStatusCommand;
use FountainTrade\InvoicingHu\Console\ProbeNavCommand;
use FountainTrade\InvoicingHu\Keys\NavKeyManager;
use FountainTrade\InvoicingHu\Lifecycle\NavPendingCredentialPurger;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Nav\NavSoftware;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;
use FountainTrade\InvoicingHu\Profile\HungarianIssuanceAdvisor;
use FountainTrade\InvoicingHu\Reporting\NavInvoiceReporter;
use Illuminate\Cache\RateLimiting\Limit;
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
        ));
        $this->app->scoped(HungarianIssuanceAdvisor::class);
        $this->app->bind(NavSoftware::class, static fn (): NavSoftware => NavSoftware::fromConfig());
        $this->app->scoped(NavClient::class);
        $this->app->scoped(NavInvoiceReporter::class);
        $this->app->scoped(NavKeyManager::class);
        $this->app->tag([NavPendingCredentialPurger::class], TenantDataPurger::TAG);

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

        if ($this->app->runningInConsole()) {
            $this->commands([ProbeNavCommand::class, MeasureNavCommand::class, NavStatusCommand::class]);
        }

        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'invoicing-hu');
    }
}
