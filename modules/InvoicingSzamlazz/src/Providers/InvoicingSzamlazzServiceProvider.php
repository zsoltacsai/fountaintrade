<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingSzamlazz\Providers;

use FountainTrade\InvoicingSzamlazz\Services\AgentClient;
use FountainTrade\InvoicingSzamlazz\Services\AgentXmlMapper;
use Illuminate\Support\ServiceProvider;

final class InvoicingSzamlazzServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing-szamlazz.php', 'invoicing-szamlazz');
        $this->app->singleton(AgentClient::class);
        $this->app->singleton(AgentXmlMapper::class);
        $this->app->singleton(SzamlazzInvoiceProvider::class);
    }
}
