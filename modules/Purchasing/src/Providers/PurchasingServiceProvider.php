<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Providers;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use FountainTrade\Core\Contracts\Privacy\PersonalDataEraser;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Inventory\Contracts\LocationReferenceGuard;
use FountainTrade\Inventory\Contracts\TableLocationReferenceGuard;
use FountainTrade\Purchasing\Console\BackfillSupplierTaxNumberKeys;
use FountainTrade\Purchasing\Contracts\OpenPurchaseOrders;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptDirectory;
use FountainTrade\Purchasing\Contracts\PurchaseReportSource;
use FountainTrade\Purchasing\Contracts\SupplierDirectory;
use FountainTrade\Purchasing\Events\PurchaseOrderChanged;
use FountainTrade\Purchasing\Events\PurchaseReceiptReversed;
use FountainTrade\Purchasing\Events\PurchaseReceived;
use FountainTrade\Purchasing\Events\SupplierCreated;
use FountainTrade\Purchasing\Events\SupplierDeleted;
use FountainTrade\Purchasing\Events\SupplierUpdated;
use FountainTrade\Purchasing\Import\PurchaseReferenceGuard;
use FountainTrade\Purchasing\Import\SupplierImportTarget;
use FountainTrade\Purchasing\Listeners\RecordPurchaseAudit;
use FountainTrade\Purchasing\Privacy\ExpiredReceiptAnonymizer;
use FountainTrade\Purchasing\Privacy\SupplierPersonalDataEraser;
use FountainTrade\Purchasing\Privacy\SupplierPersonalDataSource;
use FountainTrade\Purchasing\Privacy\SupplierTenantData;
use FountainTrade\Purchasing\Purchasing\EloquentOpenPurchaseOrders;
use FountainTrade\Purchasing\Purchasing\EloquentPurchaseReportSource;
use FountainTrade\Purchasing\Purchasing\EloquentReceiptDirectory;
use FountainTrade\Purchasing\Purchasing\EloquentSupplierDirectory;
use FountainTrade\Purchasing\Services\SupplierTaxKeyRepair;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class PurchasingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped('purchasing.location-references', fn (): TableLocationReferenceGuard => new TableLocationReferenceGuard($this->app->make(TenantContext::class), ['purchasing_receipts.location_id', 'purchasing_orders.location_id']));
        $this->app->tag(['purchasing.location-references'], LocationReferenceGuard::TAG);
        $this->app->singleton(SupplierDirectory::class, EloquentSupplierDirectory::class);
        $this->app->singleton(PurchaseReceiptDirectory::class, EloquentReceiptDirectory::class);
        $this->app->singleton(PurchaseReportSource::class, EloquentPurchaseReportSource::class);
        $this->app->singleton(OpenPurchaseOrders::class, EloquentOpenPurchaseOrders::class);
        $this->app->scoped(SupplierTaxKeyRepair::class);
        $this->app->scoped(SupplierImportTarget::class);
        $this->app->tag([SupplierImportTarget::class], ImportTarget::TAG);
        $this->app->tag([PurchaseReferenceGuard::class], ImportRevertGuard::TAG);
        $this->app->tag([SupplierPersonalDataSource::class], PersonalDataSource::TAG);
        $this->app->tag([SupplierPersonalDataEraser::class], PersonalDataEraser::TAG);
        $this->app->tag([SupplierTenantData::class], TenantPersonalDataSource::SOURCE_TAG);
        $this->app->tag([SupplierTenantData::class], TenantDataEraser::ERASER_TAG);
        $this->app->tag([ExpiredReceiptAnonymizer::class], ExpiredRecordAnonymizer::TAG);

        $config = $this->app->make(ConfigRepository::class);
        $commands = $config->get('deploy.expand_commands', []);
        $commands = is_array($commands) ? $commands : [];

        if (! in_array(BackfillSupplierTaxNumberKeys::NAME, $commands, true)) {
            $config->set('deploy.expand_commands', [...$commands, BackfillSupplierTaxNumberKeys::NAME]);
        }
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
            PurchaseReceiptReversed::class,
            PurchaseOrderChanged::class,
        ], RecordPurchaseAudit::class);

        if ($this->app->runningInConsole()) {
            $this->commands([BackfillSupplierTaxNumberKeys::class]);
        }
    }
}
