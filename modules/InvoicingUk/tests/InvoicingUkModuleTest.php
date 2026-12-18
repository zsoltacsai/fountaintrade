<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingUk\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\InvoicingUk\Profile\UnitedKingdomInvoiceProfile;
use FountainTrade\InvoicingUk\Providers\InvoicingUkServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

final class InvoicingUkModuleTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_the_module_is_discovered_with_its_dependencies_and_capability(): void
    {
        $module = $this->app->make(ModuleManager::class)->get('invoicing-uk');

        $this->assertSame(['core' => '^2.0', 'invoicing' => '^2.0'], $module->requires);
        $this->assertSame([InvoicingUkServiceProvider::class], $module->providers);
        $this->assertSame(['invoice-country-profile'], $module->provides);
    }

    public function test_manifest_version_matches_its_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertSame('fountaintrade/module-invoicing-uk', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }

    public function test_the_profile_is_bound_but_not_registered_while_the_platform_switch_is_off(): void
    {
        $this->assertInstanceOf(UnitedKingdomInvoiceProfile::class, $this->app->make(InvoicingUkServiceProvider::PROFILE_BINDING));
        $this->assertNull($this->app->make(InvoiceCountryProfileRegistry::class)->find('GB'));
    }

    public function test_the_profile_is_tagged_for_the_registry_when_the_platform_switch_is_on(): void
    {
        config(['invoicing-uk.profile_enabled' => true]);
        (new InvoicingUkServiceProvider($this->app))->register();

        $this->assertInstanceOf(UnitedKingdomInvoiceProfile::class, $this->app->make(InvoiceCountryProfileRegistry::class)->find('GB'));
        $this->assertContainsOnlyInstancesOf(InvoiceCountryProfile::class, $this->app->tagged(InvoiceCountryProfile::TAG));
    }

    public function test_the_readiness_follows_the_flag_of_the_tenant(): void
    {
        [$withFlag] = $this->tenantWithMember();
        [$withoutFlag] = $this->tenantWithMember();
        $this->enableFeature(UnitedKingdomInvoiceProfile::FLAG, FeatureScope::tenant($withFlag));
        $profile = $this->app->make(InvoicingUkServiceProvider::PROFILE_BINDING);
        $this->assertInstanceOf(UnitedKingdomInvoiceProfile::class, $profile);

        $this->assertSame([], $profile->readiness($withFlag));
        $this->assertSame([UnitedKingdomInvoiceProfile::FLAG_DISABLED], array_map(static fn ($issue) => $issue->code, $profile->readiness($withoutFlag)));
    }
}
