<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Providers;

use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;
use FountainTrade\InvoicingHu\Profile\HungarianIssuanceAdvisor;
use Illuminate\Support\ServiceProvider;

final class InvoicingHuServiceProvider extends ServiceProvider
{
    public const string PROFILE_BINDING = 'invoicing-hu.profile';

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing-hu.php', 'invoicing-hu');
        $this->app->singleton(self::PROFILE_BINDING, HungarianInvoiceProfile::class);
        $this->app->scoped(HungarianIssuanceAdvisor::class);

        if (config('invoicing-hu.profile_enabled') === true) {
            $this->app->tag([self::PROFILE_BINDING], InvoiceCountryProfile::TAG);
        }
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'invoicing-hu');
    }
}
