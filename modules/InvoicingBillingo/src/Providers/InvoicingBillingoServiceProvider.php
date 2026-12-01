<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Providers;

use FountainTrade\InvoicingBillingo\Client\BillingoClient;
use Illuminate\Support\ServiceProvider;

final class InvoicingBillingoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing-billingo.php', 'invoicing-billingo');
        $this->app->singleton(BillingoClient::class);
        $this->app->singleton(BillingoInvoiceProvider::class);
    }
}
