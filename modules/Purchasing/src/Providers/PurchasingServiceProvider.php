<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Providers;

use FountainTrade\Purchasing\Contracts\PurchaseReceiptDirectory;
use FountainTrade\Purchasing\Contracts\SupplierDirectory;
use FountainTrade\Purchasing\Events\PurchaseReceived;
use FountainTrade\Purchasing\Events\SupplierCreated;
use FountainTrade\Purchasing\Events\SupplierDeleted;
use FountainTrade\Purchasing\Events\SupplierUpdated;
use FountainTrade\Purchasing\Listeners\RecordPurchaseAudit;
use FountainTrade\Purchasing\Purchasing\EloquentReceiptDirectory;
use FountainTrade\Purchasing\Purchasing\EloquentSupplierDirectory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class PurchasingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SupplierDirectory::class, EloquentSupplierDirectory::class);
        $this->app->singleton(PurchaseReceiptDirectory::class, EloquentReceiptDirectory::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'purchasing');

        Event::listen([
            SupplierCreated::class,
            SupplierUpdated::class,
            SupplierDeleted::class,
            PurchaseReceived::class,
        ], RecordPurchaseAudit::class);
    }
}
