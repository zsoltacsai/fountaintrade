<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Providers;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\LowStockMonitor;
use FountainTrade\Inventory\Contracts\NegativeProductionStockPolicy;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLevelReader;
use FountainTrade\Inventory\Contracts\StockLots;
use FountainTrade\Inventory\Contracts\StockTakes;
use FountainTrade\Inventory\Contracts\StockTransfers;
use FountainTrade\Inventory\Events\LocationCreated;
use FountainTrade\Inventory\Events\LocationDeleted;
use FountainTrade\Inventory\Events\LocationUpdated;
use FountainTrade\Inventory\Events\StockChanged;
use FountainTrade\Inventory\Events\StockTakeStatusChanged;
use FountainTrade\Inventory\Events\StockThresholdChanged;
use FountainTrade\Inventory\Events\StockTransferred;
use FountainTrade\Inventory\Import\StockImportTarget;
use FountainTrade\Inventory\Import\StockReferenceGuard;
use FountainTrade\Inventory\Import\StockThresholdImportTarget;
use FountainTrade\Inventory\Listeners\RecordInventoryAudit;
use FountainTrade\Inventory\Onboarding\FirstLocationStep;
use FountainTrade\Inventory\Privacy\InventoryTenantData;
use FountainTrade\Inventory\Services\DenyNegativeProductionStock;
use FountainTrade\Inventory\Services\EloquentLocationDirectory;
use FountainTrade\Inventory\Services\EloquentLowStockMonitor;
use FountainTrade\Inventory\Services\EloquentStockLedger;
use FountainTrade\Inventory\Services\EloquentStockLevelReader;
use FountainTrade\Inventory\Services\EloquentStockLots;
use FountainTrade\Inventory\Services\EloquentStockTakes;
use FountainTrade\Inventory\Services\EloquentStockTransfers;
use FountainTrade\Inventory\Services\InventoryDataPurger;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LocationDirectory::class, EloquentLocationDirectory::class);
        $this->app->bindIf(NegativeProductionStockPolicy::class, DenyNegativeProductionStock::class);
        $this->app->scoped(StockLedger::class, EloquentStockLedger::class);
        $this->app->scoped(StockLevelReader::class, EloquentStockLevelReader::class);
        $this->app->scoped(StockLots::class, EloquentStockLots::class);
        $this->app->scoped(LowStockMonitor::class, EloquentLowStockMonitor::class);
        $this->app->scoped(StockTransfers::class, EloquentStockTransfers::class);
        $this->app->scoped(StockTakes::class, EloquentStockTakes::class);
        $this->app->scoped(StockImportTarget::class);
        $this->app->scoped(StockThresholdImportTarget::class);
        $this->app->tag([StockImportTarget::class, StockThresholdImportTarget::class], ImportTarget::TAG);
        $this->app->singleton(InventoryDataPurger::class);
        $this->app->tag([InventoryDataPurger::class], TenantDataPurger::TAG);
        $this->app->tag([StockReferenceGuard::class], ImportRevertGuard::TAG);
        $this->app->tag([InventoryTenantData::class], TenantPersonalDataSource::SOURCE_TAG);
        $this->app->tag([FirstLocationStep::class], OnboardingStep::TAG);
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
            StockThresholdChanged::class,
            StockTransferred::class,
            StockTakeStatusChanged::class,
        ], RecordInventoryAudit::class);
    }
}
