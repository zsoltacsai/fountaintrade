<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Providers;

use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\InvoicingBillingo\Client\BillingoClient;
use FountainTrade\InvoicingBillingo\Privacy\BillingoTenantData;
use FountainTrade\InvoicingBillingo\Services\BillingoBuyerFingerprint;
use FountainTrade\InvoicingBillingo\Services\BillingoConfigurationAudit;
use FountainTrade\InvoicingBillingo\Services\BillingoConfigurationCatalog;
use FountainTrade\InvoicingBillingo\Services\BillingoDocumentMapper;
use FountainTrade\InvoicingBillingo\Services\BillingoDocumentVerifier;
use FountainTrade\InvoicingBillingo\Services\BillingoPartnerVerifier;
use FountainTrade\InvoicingBillingo\Services\BillingoSellerProfileVerifier;
use FountainTrade\InvoicingBillingo\Services\BillingoTenantMappingDirectory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class InvoicingBillingoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing-billingo.php', 'invoicing-billingo');
        $this->app->singleton(BillingoClient::class);
        $this->app->scoped(BillingoBuyerFingerprint::class);
        $this->app->singleton(BillingoConfigurationCatalog::class);
        $this->app->scoped(BillingoSellerProfileVerifier::class);
        $this->app->scoped(BillingoDocumentMapper::class);
        $this->app->scoped(BillingoDocumentVerifier::class);
        $this->app->scoped(BillingoConfigurationAudit::class);
        $this->app->singleton(BillingoPartnerVerifier::class);
        $this->app->scoped(BillingoTenantMappingDirectory::class);
        $this->app->scoped(BillingoInvoiceProvider::class);
        $this->app->tag([BillingoTenantData::class], TenantDataEraser::ERASER_TAG);
    }

    public function boot(): void
    {
        RateLimiter::for('invoicing-billingo-api', static fn (Request $request): array => [
            Limit::perMinute(6)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(60)->by('ip:'.$request->ip()),
        ]);

        if (config('invoicing-billingo.issuance_enabled') === true) {
            config(['invoicing.providers.billingo' => BillingoInvoiceProvider::class]);
        }

        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'invoicing-billingo');
    }
}
