<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Providers;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Console\VerifyOwnDocuments;
use FountainTrade\InvoicingOwn\Documents\IssueOwnDocument;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentWriter;
use FountainTrade\InvoicingOwn\Lifecycle\OwnInvoicingDataPurger;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use FountainTrade\InvoicingOwn\Quota\EloquentIssuedDocumentCounter;
use FountainTrade\InvoicingOwn\Quota\IssuedDocumentCounter;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuota;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class InvoicingOwnServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing-own.php', 'invoicing-own');
        $this->app->scoped(OwnInvoicerActivation::class);
        $this->app->scoped(OwnInvoiceQuota::class);
        $this->app->scoped(OwnInvoiceProvider::class);
        $this->app->scoped(OwnSeriesManager::class);
        $this->app->scoped(OwnDocumentWriter::class);
        $this->app->scoped(IssueOwnDocument::class);
        $this->app->bind(IssuedDocumentCounter::class, EloquentIssuedDocumentCounter::class);
        $this->app->tag([OwnInvoicingDataPurger::class], TenantDataPurger::TAG);
    }

    public function boot(): void
    {
        if (config('invoicing-own.issuance_enabled') === true) {
            config(['invoicing.providers.own' => OwnInvoiceProvider::class]);
        }

        RateLimiter::for('invoicing-own-manage', static fn (Request $request): array => [
            Limit::perMinute(10)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(60)->by('ip:'.$request->ip()),
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([VerifyOwnDocuments::class]);
        }

        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'invoicing-own');
    }
}
