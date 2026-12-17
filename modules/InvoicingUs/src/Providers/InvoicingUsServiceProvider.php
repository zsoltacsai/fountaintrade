<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingUs\Providers;

use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\InvoicingUs\Profile\UnitedStatesInvoiceProfile;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

final class InvoicingUsServiceProvider extends ServiceProvider
{
    public const string PROFILE_BINDING = 'invoicing-us.profile';

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing-us.php', 'invoicing-us');
        $this->app->scoped(self::PROFILE_BINDING, static fn (Application $app): UnitedStatesInvoiceProfile => new UnitedStatesInvoiceProfile($app->make(FeatureFlags::class)));

        if (config('invoicing-us.profile_enabled') === true) {
            $this->app->tag([self::PROFILE_BINDING], InvoiceCountryProfile::TAG);
        }
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'invoicing-us');
    }
}
