<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Providers;

use FountainTrade\Cash\Cash\EloquentCashBook;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Events\CashMovementRecorded;
use FountainTrade\Cash\Events\CashRegisterCreated;
use FountainTrade\Cash\Events\CashSessionClosed;
use FountainTrade\Cash\Events\CashSessionOpened;
use FountainTrade\Cash\Listeners\RecordCashAudit;
use FountainTrade\Cash\Listeners\RecordCashSale;
use FountainTrade\Cash\Privacy\CashTenantData;
use FountainTrade\Cash\Services\CashDataPurger;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\Inventory\Contracts\LocationReferenceGuard;
use FountainTrade\Inventory\Contracts\TableLocationReferenceGuard;
use FountainTrade\Pos\Events\SaleCompleted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class CashServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped('cash.location-references', fn (): TableLocationReferenceGuard => new TableLocationReferenceGuard($this->app->make(TenantContext::class), ['cash_registers.location_id']));
        $this->app->tag(['cash.location-references'], LocationReferenceGuard::TAG);
        $this->app->bind(CashBook::class, EloquentCashBook::class);
        $this->app->tag([CashDataPurger::class], TenantDataPurger::TAG);
        $this->app->tag([CashTenantData::class], TenantPersonalDataSource::SOURCE_TAG);
        $this->app->tag([CashTenantData::class], TenantDataEraser::ERASER_TAG);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'cash-management');

        Event::listen([
            CashRegisterCreated::class,
            CashSessionOpened::class,
            CashSessionClosed::class,
            CashMovementRecorded::class,
        ], RecordCashAudit::class);

        Event::listen(SaleCompleted::class, RecordCashSale::class);
    }
}
