<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Providers;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\Manufacturing\Contracts\BomDirectory;
use FountainTrade\Manufacturing\Events\BomChanged;
use FountainTrade\Manufacturing\Events\ManufacturingSettingsChanged;
use FountainTrade\Manufacturing\Import\BomReferenceGuard;
use FountainTrade\Manufacturing\Listeners\RecordManufacturingAudit;
use FountainTrade\Manufacturing\Privacy\ManufacturingTenantData;
use FountainTrade\Manufacturing\Services\EloquentBomDirectory;
use FountainTrade\Manufacturing\Services\ManufacturingDataPurger;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class ManufacturingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SettingsStore::class);
        $this->app->singleton(BomDirectory::class, EloquentBomDirectory::class);
        $this->app->tag([ManufacturingDataPurger::class], TenantDataPurger::TAG);
        $this->app->tag([BomReferenceGuard::class], ImportRevertGuard::TAG);
        $this->app->tag([ManufacturingTenantData::class], TenantPersonalDataSource::SOURCE_TAG);
        $this->app->tag([ManufacturingTenantData::class], TenantDataEraser::ERASER_TAG);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'manufacturing');

        Event::listen([ManufacturingSettingsChanged::class, BomChanged::class], RecordManufacturingAudit::class);
    }
}
