<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Providers;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Events\LocationCreated;
use FountainTrade\Inventory\Events\LocationDeleted;
use FountainTrade\Inventory\Events\LocationUpdated;
use FountainTrade\Inventory\Events\StockChanged;
use FountainTrade\Inventory\Import\StockImportTarget;
use FountainTrade\Inventory\Import\StockReferenceGuard;
use FountainTrade\Inventory\Listeners\RecordInventoryAudit;
use FountainTrade\Inventory\Services\EloquentLocationDirectory;
use FountainTrade\Inventory\Services\EloquentStockLedger;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LocationDirectory::class, EloquentLocationDirectory::class);
        $this->app->scoped(StockLedger::class, EloquentStockLedger::class);
        $this->app->scoped(StockImportTarget::class);
        $this->app->tag([StockImportTarget::class], ImportTarget::TAG);
        $this->app->tag([StockReferenceGuard::class], ImportRevertGuard::TAG);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'inventory');

        Event::listen([
            LocationCreated::class,
            LocationUpdated::class,
            LocationDeleted::class,
            StockChanged::class,
        ], RecordInventoryAudit::class);
    }
}
