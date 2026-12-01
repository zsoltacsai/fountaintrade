<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Providers;

use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Events\SaleCompleted;
use FountainTrade\Pos\Listeners\RecordPosAudit;
use FountainTrade\Pos\Sales\EloquentSaleDirectory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class PosServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SaleDirectory::class, EloquentSaleDirectory::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'pos');

        Event::listen(SaleCompleted::class, RecordPosAudit::class);
    }
}
