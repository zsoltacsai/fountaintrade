<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Providers;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\Manufacturing\Contracts\AssemblableQuantity;
use FountainTrade\Manufacturing\Contracts\BomDirectory;
use FountainTrade\Manufacturing\Contracts\ManufacturingReportSource;
use FountainTrade\Manufacturing\Contracts\MaterialRequirements;
use FountainTrade\Manufacturing\Contracts\ProductionOrderDirectory;
use FountainTrade\Manufacturing\Contracts\SaleComponentResolver;
use FountainTrade\Manufacturing\Costing\CatalogComponentCostSource;
use FountainTrade\Manufacturing\Costing\ComponentCostSource;
use FountainTrade\Manufacturing\Events\BomChanged;
use FountainTrade\Manufacturing\Events\ManufacturingSettingsChanged;
use FountainTrade\Manufacturing\Events\ProductionCompleted;
use FountainTrade\Manufacturing\Events\ProductionOrderChanged;
use FountainTrade\Manufacturing\Events\ProductionReversed;
use FountainTrade\Manufacturing\Import\BomImportTarget;
use FountainTrade\Manufacturing\Import\BomReferenceGuard;
use FountainTrade\Manufacturing\Listeners\RecordManufacturingAudit;
use FountainTrade\Manufacturing\Orders\EloquentProductionOrderDirectory;
use FountainTrade\Manufacturing\Privacy\ExpiredCompletionAnonymizer;
use FountainTrade\Manufacturing\Privacy\ManufacturingRetentionRules;
use FountainTrade\Manufacturing\Privacy\ManufacturingTenantData;
use FountainTrade\Manufacturing\Reports\ManufacturingReports;
use FountainTrade\Manufacturing\Sales\EloquentAssemblableQuantity;
use FountainTrade\Manufacturing\Sales\EloquentSaleComponentResolver;
use FountainTrade\Manufacturing\Services\EloquentBomDirectory;
use FountainTrade\Manufacturing\Services\ManufacturingDataPurger;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use FountainTrade\Manufacturing\Shortages\EloquentMaterialRequirements;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class ManufacturingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SettingsStore::class);
        $this->app->bind(ComponentCostSource::class, CatalogComponentCostSource::class);
        $this->app->singleton(BomDirectory::class, EloquentBomDirectory::class);
        $this->app->singleton(ProductionOrderDirectory::class, EloquentProductionOrderDirectory::class);
        $this->app->singleton(SaleComponentResolver::class, EloquentSaleComponentResolver::class);
        $this->app->singleton(AssemblableQuantity::class, EloquentAssemblableQuantity::class);
        $this->app->singleton(MaterialRequirements::class, EloquentMaterialRequirements::class);
        $this->app->singleton(ManufacturingReportSource::class, ManufacturingReports::class);
        $this->app->tag([ManufacturingRetentionRules::class], RetentionRuleSource::TAG);
        $this->app->tag([ExpiredCompletionAnonymizer::class], ExpiredRecordAnonymizer::TAG);
        $this->app->tag([ManufacturingDataPurger::class], TenantDataPurger::TAG);
        $this->app->scoped(BomImportTarget::class);
        $this->app->tag([BomImportTarget::class], ImportTarget::TAG);
        $this->app->tag([BomReferenceGuard::class], ImportRevertGuard::TAG);
        $this->app->tag([ManufacturingTenantData::class], TenantPersonalDataSource::SOURCE_TAG);
        $this->app->tag([ManufacturingTenantData::class], TenantDataEraser::ERASER_TAG);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'manufacturing');

        Event::listen([ManufacturingSettingsChanged::class, BomChanged::class, ProductionOrderChanged::class, ProductionCompleted::class, ProductionReversed::class], RecordManufacturingAudit::class);
    }
}
