<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Providers;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use FountainTrade\Core\Contracts\Privacy\PersonalDataEraser;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Pos\Closings\EloquentDailyClosingDirectory;
use FountainTrade\Pos\Contracts\DailyClosingDirectory;
use FountainTrade\Pos\Contracts\ReturnDirectory;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Events\DailyClosingCreated;
use FountainTrade\Pos\Events\SaleCompleted;
use FountainTrade\Pos\Events\SaleReturned;
use FountainTrade\Pos\Import\SaleReferenceGuard;
use FountainTrade\Pos\Listeners\RecordPosAudit;
use FountainTrade\Pos\Privacy\ExpiredSaleAnonymizer;
use FountainTrade\Pos\Privacy\SalePersonalDataEraser;
use FountainTrade\Pos\Privacy\SalePersonalDataSource;
use FountainTrade\Pos\Privacy\SaleTenantData;
use FountainTrade\Pos\Returns\EloquentReturnDirectory;
use FountainTrade\Pos\Sales\EloquentSaleDirectory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class PosServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SaleDirectory::class, EloquentSaleDirectory::class);
        $this->app->singleton(ReturnDirectory::class, EloquentReturnDirectory::class);
        $this->app->singleton(DailyClosingDirectory::class, EloquentDailyClosingDirectory::class);
        $this->app->tag([SaleReferenceGuard::class], ImportRevertGuard::TAG);
        $this->app->tag([SalePersonalDataSource::class], PersonalDataSource::TAG);
        $this->app->tag([SalePersonalDataEraser::class], PersonalDataEraser::TAG);
        $this->app->tag([SaleTenantData::class], TenantDataEraser::ERASER_TAG);
        $this->app->tag([ExpiredSaleAnonymizer::class], ExpiredRecordAnonymizer::TAG);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'pos');

        Event::listen([
            SaleCompleted::class,
            SaleReturned::class,
            DailyClosingCreated::class,
        ], RecordPosAudit::class);
    }
}
