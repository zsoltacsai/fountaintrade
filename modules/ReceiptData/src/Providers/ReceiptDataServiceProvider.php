<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Providers;

use FountainTrade\ReceiptData\Services\NavReceiptAuthToken;
use FountainTrade\ReceiptData\Services\NavReceiptReferenceData;
use FountainTrade\ReceiptData\Services\NavVatCategoryMappings;
use Illuminate\Support\ServiceProvider;

final class ReceiptDataServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/receipt-data.php', 'receipt-data');
        $this->app->singleton(NavReceiptAuthToken::class);
        $this->app->singleton(NavReceiptReferenceData::class);
        $this->app->singleton(NavVatCategoryMappings::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'receipt-data');
    }
}
