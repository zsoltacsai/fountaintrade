<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Providers;

use FountainTrade\Catalog\Catalog\EloquentProductBrandCatalog;
use FountainTrade\Catalog\Catalog\EloquentProductCatalog;
use FountainTrade\Catalog\Catalog\EloquentProductCategoryCatalog;
use FountainTrade\Catalog\Catalog\EloquentProductCategoryPaths;
use FountainTrade\Catalog\Catalog\EloquentProductIdLookup;
use FountainTrade\Catalog\Catalog\EloquentProductImageSource;
use FountainTrade\Catalog\Catalog\EloquentProductListing;
use FountainTrade\Catalog\Catalog\EloquentProductPriceHistory;
use FountainTrade\Catalog\Catalog\EloquentProductVariantCatalog;
use FountainTrade\Catalog\Contracts\ProductBrandCatalog;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductCategoryCatalog;
use FountainTrade\Catalog\Contracts\ProductCategoryPaths;
use FountainTrade\Catalog\Contracts\ProductIdLookup;
use FountainTrade\Catalog\Contracts\ProductImageSource;
use FountainTrade\Catalog\Contracts\ProductListing;
use FountainTrade\Catalog\Contracts\ProductPriceHistory;
use FountainTrade\Catalog\Contracts\ProductVariantCatalog;
use FountainTrade\Catalog\Events\ProductArchived;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Catalog\Events\ProductRestored;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Catalog\Events\ProductVariantCreated;
use FountainTrade\Catalog\Events\ProductVariantDeleted;
use FountainTrade\Catalog\Events\ProductVariantUpdated;
use FountainTrade\Catalog\Import\ProductImportTarget;
use FountainTrade\Catalog\Listeners\RecordProductAudit;
use FountainTrade\Catalog\Services\CatalogDataPurger;
use FountainTrade\Catalog\Services\ProductLookups;
use FountainTrade\Catalog\Services\ProductPricing;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/catalog.php', 'catalog');
        $this->app->scoped(ProductPricing::class);
        $this->app->scoped(ProductLookups::class);
        $this->app->scoped(ProductCatalog::class, EloquentProductCatalog::class);
        $this->app->scoped(ProductListing::class, EloquentProductListing::class);
        $this->app->singleton(ProductPriceHistory::class, EloquentProductPriceHistory::class);
        $this->app->singleton(ProductVariantCatalog::class, EloquentProductVariantCatalog::class);
        $this->app->singleton(ProductIdLookup::class, EloquentProductIdLookup::class);
        $this->app->singleton(ProductCategoryCatalog::class, EloquentProductCategoryCatalog::class);
        $this->app->singleton(ProductBrandCatalog::class, EloquentProductBrandCatalog::class);
        $this->app->scoped(ProductCategoryPaths::class, EloquentProductCategoryPaths::class);
        $this->app->scoped(ProductImageSource::class, EloquentProductImageSource::class);
        $this->app->scoped(ProductImportTarget::class);
        $this->app->tag([ProductImportTarget::class], ImportTarget::TAG);
        $this->app->singleton(CatalogDataPurger::class);
        $this->app->tag([CatalogDataPurger::class], TenantDataPurger::TAG);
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
            ProductArchived::class,
            ProductRestored::class,
            ProductVariantCreated::class,
            ProductVariantUpdated::class,
            ProductVariantDeleted::class,
        ], RecordProductAudit::class);
    }
}
