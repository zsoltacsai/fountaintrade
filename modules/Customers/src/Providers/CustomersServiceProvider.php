<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Providers;

use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Customers\Console\BackfillCustomerTaxNumberKeys;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Customers\Customers\EloquentCustomerDirectory;
use FountainTrade\Customers\Events\CustomerCreated;
use FountainTrade\Customers\Events\CustomerDeleted;
use FountainTrade\Customers\Events\CustomerUpdated;
use FountainTrade\Customers\Import\CustomerImportTarget;
use FountainTrade\Customers\Listeners\RecordCustomerAudit;
use FountainTrade\Customers\Services\CustomerTaxKeyRepair;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class CustomersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CustomerDirectory::class, EloquentCustomerDirectory::class);
        $this->app->scoped(CustomerTaxKeyRepair::class);
        $this->app->scoped(CustomerImportTarget::class);
        $this->app->tag([CustomerImportTarget::class], ImportTarget::TAG);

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
            $this->commands([BackfillCustomerTaxNumberKeys::class]);
        }
    }
}
