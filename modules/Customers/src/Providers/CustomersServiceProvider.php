<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Providers;

use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Privacy\PersonalDataEraser;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Customers\Console\BackfillCustomerTaxNumberClaims;
use FountainTrade\Customers\Console\BackfillCustomerTaxNumberKeys;
use FountainTrade\Customers\Console\ReportCustomerTaxDuplicates;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Customers\Contracts\CustomerResolver;
use FountainTrade\Customers\Customers\EloquentCustomerDirectory;
use FountainTrade\Customers\Customers\EloquentCustomerResolver;
use FountainTrade\Customers\Events\CustomerCreated;
use FountainTrade\Customers\Events\CustomerDeleted;
use FountainTrade\Customers\Events\CustomerUpdated;
use FountainTrade\Customers\Import\CustomerImportTarget;
use FountainTrade\Customers\Listeners\RecordCustomerAudit;
use FountainTrade\Customers\Privacy\CustomerPersonalDataEraser;
use FountainTrade\Customers\Privacy\CustomerPersonalDataSource;
use FountainTrade\Customers\Privacy\CustomerTenantData;
use FountainTrade\Customers\Services\CustomerTaxKeyRepair;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class CustomersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CustomerDirectory::class, EloquentCustomerDirectory::class);
        $this->app->scoped(CustomerResolver::class, EloquentCustomerResolver::class);
        $this->app->scoped(CustomerTaxKeyRepair::class);
        $this->app->scoped(CustomerImportTarget::class);
        $this->app->tag([CustomerImportTarget::class], ImportTarget::TAG);
        $this->app->tag([CustomerPersonalDataSource::class], PersonalDataSource::TAG);
        $this->app->tag([CustomerPersonalDataEraser::class], PersonalDataEraser::TAG);
        $this->app->tag([CustomerTenantData::class], TenantPersonalDataSource::SOURCE_TAG);
        $this->app->tag([CustomerTenantData::class], TenantDataEraser::ERASER_TAG);

        $config = $this->app->make(ConfigRepository::class);
        $commands = $config->get('deploy.expand_commands', []);
        $commands = is_array($commands) ? $commands : [];

        if (! in_array(BackfillCustomerTaxNumberKeys::NAME, $commands, true)) {
            $config->set('deploy.expand_commands', [...$commands, BackfillCustomerTaxNumberKeys::NAME]);
        }
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'customers');

        Event::listen([
            CustomerCreated::class,
            CustomerUpdated::class,
            CustomerDeleted::class,
        ], RecordCustomerAudit::class);

        if ($this->app->runningInConsole()) {
            $this->commands([BackfillCustomerTaxNumberKeys::class, BackfillCustomerTaxNumberClaims::class, ReportCustomerTaxDuplicates::class]);
        }
    }
}
