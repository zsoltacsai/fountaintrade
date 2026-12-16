<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;
use FountainTrade\InvoicingHu\Profile\HungarianIssuanceAdvisor;
use FountainTrade\InvoicingHu\Providers\InvoicingHuServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

final class InvoicingHuModuleTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_the_module_is_discovered_with_its_dependencies_and_capability(): void
    {
        $module = $this->app->make(ModuleManager::class)->get('invoicing-hu');

        $this->assertSame(['core' => '^2.0', 'invoicing' => '^2.0'], $module->requires);
        $this->assertSame([InvoicingHuServiceProvider::class], $module->providers);
        $this->assertSame(['invoice-country-profile'], $module->provides);
    }

    public function test_manifest_version_matches_its_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertSame('fountaintrade/module-invoicing-hu', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }

    public function test_the_profile_is_bound_but_not_registered_while_the_platform_switch_is_off(): void
    {
        $this->assertInstanceOf(HungarianInvoiceProfile::class, $this->app->make(InvoicingHuServiceProvider::PROFILE_BINDING));
        $this->assertNull($this->app->make(InvoiceCountryProfileRegistry::class)->find('HU'));
    }

    public function test_the_profile_is_tagged_for_the_registry_when_the_platform_switch_is_on(): void
    {
        config(['invoicing-hu.profile_enabled' => true]);
        (new InvoicingHuServiceProvider($this->app))->register();

        $profile = $this->app->make(InvoiceCountryProfileRegistry::class)->find('HU');

        $this->assertInstanceOf(HungarianInvoiceProfile::class, $profile);
        $this->assertContainsOnlyInstancesOf(InvoiceCountryProfile::class, $this->app->tagged(InvoiceCountryProfile::TAG));
    }

    public function test_the_readiness_follows_the_flag_of_the_tenant_and_reporting_stays_unavailable(): void
    {
        [$withFlag] = $this->tenantWithMember();
        [$withoutFlag] = $this->tenantWithMember();
        $this->enableFeature(HungarianInvoiceProfile::FLAG, FeatureScope::tenant($withFlag));
        $profile = $this->app->make(InvoicingHuServiceProvider::PROFILE_BINDING);
        $this->assertInstanceOf(HungarianInvoiceProfile::class, $profile);

        $this->assertSame([HungarianInvoiceProfile::REPORTING_UNAVAILABLE], array_map(static fn ($issue) => $issue->code, $profile->readiness($withFlag)));
        $this->assertSame([HungarianInvoiceProfile::FLAG_DISABLED, HungarianInvoiceProfile::REPORTING_UNAVAILABLE], array_map(static fn ($issue) => $issue->code, $profile->readiness($withoutFlag)));
    }

    public function test_the_advisor_is_resolved_from_the_container(): void
    {
        $this->assertInstanceOf(HungarianIssuanceAdvisor::class, $this->app->make(HungarianIssuanceAdvisor::class));
    }
}
