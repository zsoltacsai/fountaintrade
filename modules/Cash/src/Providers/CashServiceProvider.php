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
use FountainTrade\Pos\Events\SaleCompleted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class CashServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CashBook::class, EloquentCashBook::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'cash');

        Event::listen([
            CashRegisterCreated::class,
            CashSessionOpened::class,
            CashSessionClosed::class,
            CashMovementRecorded::class,
        ], RecordCashAudit::class);

        Event::listen(SaleCompleted::class, RecordCashSale::class);
    }
}
