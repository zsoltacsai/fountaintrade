<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingNavIncoming\Providers;

use FountainTrade\InvoicingNavIncoming\Services\NavOnlineInvoiceTokenExchange;
use Illuminate\Support\ServiceProvider;

final class InvoicingNavIncomingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing-nav-incoming.php', 'invoicing-nav-incoming');
        $this->app->singleton(NavOnlineInvoiceTokenExchange::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'invoicing-nav-incoming');
    }
}
