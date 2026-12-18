<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingUk\Providers;

use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\InvoicingUk\Profile\UnitedKingdomInvoiceProfile;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

final class InvoicingUkServiceProvider extends ServiceProvider
{
    public const string PROFILE_BINDING = 'invoicing-uk.profile';

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing-uk.php', 'invoicing-uk');
        $this->app->scoped(self::PROFILE_BINDING, static fn (Application $app): UnitedKingdomInvoiceProfile => new UnitedKingdomInvoiceProfile($app->make(FeatureFlags::class)));

        if (config('invoicing-uk.profile_enabled') === true) {
            $this->app->tag([self::PROFILE_BINDING], InvoiceCountryProfile::TAG);
        }
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'invoicing-uk');
    }
}
