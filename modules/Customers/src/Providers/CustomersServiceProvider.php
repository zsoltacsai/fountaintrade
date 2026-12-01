<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Providers;

use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Customers\Customers\EloquentCustomerDirectory;
use FountainTrade\Customers\Events\CustomerCreated;
use FountainTrade\Customers\Events\CustomerDeleted;
use FountainTrade\Customers\Events\CustomerUpdated;
use FountainTrade\Customers\Listeners\RecordCustomerAudit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class CustomersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CustomerDirectory::class, EloquentCustomerDirectory::class);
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
    }
}
