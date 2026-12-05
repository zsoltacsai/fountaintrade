<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Providers;

use FountainTrade\Invoicing\Contracts\InvoiceDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\Invoicing\Events\InvoiceDeleted;
use FountainTrade\Invoicing\Events\InvoiceDrafted;
use FountainTrade\Invoicing\Events\InvoiceIssued;
use FountainTrade\Invoicing\Events\InvoiceProviderSelected;
use FountainTrade\Invoicing\Events\InvoiceUpdated;
use FountainTrade\Invoicing\Events\NavTechnicalUserCredentialsChanged;
use FountainTrade\Invoicing\Invoices\ConfiguredInvoiceProviderRegistry;
use FountainTrade\Invoicing\Invoices\EloquentInvoiceDirectory;
use FountainTrade\Invoicing\Invoices\EloquentInvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Invoices\EloquentNavTechnicalUserSettingsDirectory;
use FountainTrade\Invoicing\Listeners\RecordInvoiceAudit;
use FountainTrade\Invoicing\Listeners\RecordNavCredentialsAudit;
use FountainTrade\Invoicing\Listeners\RecordProviderSelectionAudit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class InvoicingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing.php', 'invoicing');
        $this->app->singleton(InvoiceDirectory::class, EloquentInvoiceDirectory::class);
        $this->app->singleton(InvoiceProviderRegistry::class, ConfiguredInvoiceProviderRegistry::class);
        $this->app->scoped(InvoiceProviderSettingsDirectory::class, EloquentInvoiceProviderSettingsDirectory::class);
        $this->app->scoped(NavTechnicalUserSettingsDirectory::class, EloquentNavTechnicalUserSettingsDirectory::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'invoicing');

        Event::listen([
            InvoiceDrafted::class,
            InvoiceIssued::class,
            InvoiceUpdated::class,
            InvoiceDeleted::class,
        ], RecordInvoiceAudit::class);
        Event::listen(InvoiceProviderSelected::class, RecordProviderSelectionAudit::class);
        Event::listen(NavTechnicalUserCredentialsChanged::class, RecordNavCredentialsAudit::class);
    }
}
