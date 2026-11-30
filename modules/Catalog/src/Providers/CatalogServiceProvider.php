<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Providers;

use FountainTrade\Catalog\Catalog\EloquentProductCatalog;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Catalog\Listeners\RecordProductAudit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProductCatalog::class, EloquentProductCatalog::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'catalog');

        Event::listen([
            ProductCreated::class,
            ProductUpdated::class,
            ProductDeleted::class,
        ], RecordProductAudit::class);
    }
}
