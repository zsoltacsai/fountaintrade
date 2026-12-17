<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use App\Modules\ModuleManager;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\LegacyProviderPolicy;
use FountainTrade\Invoicing\Invoices\FeatureLegacyProviderPolicy;
use FountainTrade\Invoicing\Invoices\LegacyProviderOverrides;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Fakes\FakeInvoiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class LegacyProviderVisibilityTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'invoicing.providers.fake' => FakeInvoiceProvider::class,
            'invoicing.legacy_provider_codes' => ['fake'],
        ]);
    }

    public function test_before_the_launch_the_legacy_provider_is_offered_and_selectable(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('invoicing.provider'))->assertOk()->assertJsonPath('available_providers', ['fake']);
        $this->actingAs($manager)->putJson(route('invoicing.provider.select'), ['provider_code' => 'fake', 'credentials' => ['api_key' => 'fake-api-secret-1234']])
            ->assertOk()->assertJsonPath('active_provider', 'fake');
    }

    public function test_after_the_launch_the_legacy_provider_is_hidden_and_cannot_be_selected_on_the_server(): void
    {
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG);
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('invoicing.provider'))->assertOk()->assertJsonPath('available_providers', []);
        $this->actingAs($manager)->putJson(route('invoicing.provider.select'), ['provider_code' => 'fake', 'credentials' => ['api_key' => 'fake-api-secret-1234']])
            ->assertUnprocessable()->assertJsonValidationErrors('provider_code');

        $this->assertSame(0, DB::table('invoicing_provider_settings')->where('tenant_id', $tenantId)->count());
        $this->assertDatabaseMissing('core_audit_logs', ['action' => 'invoicing.provider.selected', 'tenant_id' => $tenantId]);
    }

    public function test_the_settings_directory_refuses_a_hidden_provider_even_without_the_controller(): void
    {
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG);
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->expectException(InvalidInvoice::class);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
    }

    public function test_an_existing_legacy_connection_keeps_working_but_is_not_listed(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->putJson(route('invoicing.provider.select'), ['provider_code' => 'fake', 'credentials' => ['api_key' => 'fake-api-secret-1234']])->assertOk();
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG);

        $this->actingAs($manager)->getJson(route('invoicing.provider'))
            ->assertOk()
            ->assertJsonPath('available_providers', [])
            ->assertJsonPath('configured_providers', [])
            ->assertJsonPath('active_provider', 'fake');
        $registry = $this->app->make(InvoiceProviderRegistry::class);
        $provider = $registry->find('fake');
        $this->assertNotNull($provider);
        $this->assertTrue($registry->availableForTenant($provider));
        $this->assertTrue($this->app->make(InvoiceProviderSettingsDirectory::class)->credentialsFor('fake')?->configured());
    }

    public function test_the_platform_administrator_can_keep_the_provider_visible_for_one_tenant_or_for_everyone(): void
    {
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG);
        [$excepted, $exceptedManager] = $this->tenantWithMember(SystemRole::Manager);
        [$other, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $administrator = $this->platformAdministrator();
        $overrides = $this->app->make(LegacyProviderOverrides::class);
        $overrides->grant($administrator, $excepted, 'Pilot tenant needs the old provider');

        $this->actAsTenant($excepted);
        $this->actingAs($exceptedManager)->getJson(route('invoicing.provider'))->assertJsonPath('available_providers', ['fake']);
        $this->actAsTenant($other);
        $this->actingAs($otherManager)->getJson(route('invoicing.provider'))->assertJsonPath('available_providers', []);

        $overrides->grant($administrator, null, 'Platform wide exception');

        $this->actingAs($otherManager)->getJson(route('invoicing.provider'))->assertJsonPath('available_providers', ['fake']);

        $overrides->revoke($administrator, null, 'Exception ended');
        $overrides->revoke($administrator, $excepted, 'Exception ended');

        $this->actingAs($otherManager)->getJson(route('invoicing.provider'))->assertJsonPath('available_providers', []);
        $this->actAsTenant($excepted);
        $this->actingAs($exceptedManager)->getJson(route('invoicing.provider'))->assertJsonPath('available_providers', []);
    }

    public function test_a_tenant_exception_can_also_withdraw_a_platform_wide_override(): void
    {
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG);
        $this->app->make(LegacyProviderOverrides::class)->grant($this->platformAdministrator(), null, 'Platform wide exception');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->disableFeature(FeatureLegacyProviderPolicy::LEGACY_VISIBLE_FLAG, FeatureScope::tenant((string) $tenantId));
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('invoicing.provider'))->assertJsonPath('available_providers', []);
    }

    public function test_a_tenant_flag_alone_does_not_launch_the_own_invoicer(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG, FeatureScope::tenant((string) $tenantId));
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('invoicing.provider'))->assertJsonPath('available_providers', ['fake']);
    }

    public function test_billingo_and_szamlazz_are_the_default_legacy_providers_and_others_are_not_affected(): void
    {
        config(['invoicing.legacy_provider_codes' => ['billingo', 'szamlazz']]);
        $this->enableFeature(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG);
        $policy = $this->app->make(LegacyProviderPolicy::class);

        $this->assertTrue($policy->selectable('fake'));
        $this->assertTrue($policy->selectable('own'));
        $this->assertFalse($policy->selectable('billingo'));
        $this->assertFalse($policy->selectable('szamlazz'));
    }

    public function test_the_flags_are_hidden_from_the_browser_and_off_by_default(): void
    {
        $hidden = $this->app->make(ModuleManager::class)->hiddenFeatures();

        $this->assertContains(FeatureLegacyProviderPolicy::OWN_INVOICER_LIVE_FLAG, $hidden);
        $this->assertContains(FeatureLegacyProviderPolicy::LEGACY_VISIBLE_FLAG, $hidden);
        $defaults = require dirname(__DIR__, 2).'/config/invoicing.php';
        $this->assertSame(['billingo', 'szamlazz'], $defaults['legacy_provider_codes']);
    }

    public function test_every_route_of_the_legacy_provider_modules_is_behind_the_visibility_middleware(): void
    {
        $guarded = ['FountainTrade\\InvoicingBillingo\\' => 'billingo', 'FountainTrade\\InvoicingSzamlazz\\' => 'szamlazz'];
        $seen = ['billingo' => 0, 'szamlazz' => 0];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $action = $route->getActionName();

            foreach ($guarded as $namespace => $code) {
                if (! str_starts_with($action, $namespace)) {
                    continue;
                }

                $seen[$code]++;
                $this->assertContains('invoicing.provider-visible:'.$code, $route->gatherMiddleware(), $action.' must be behind the visibility middleware');
            }
        }

        $this->assertGreaterThan(0, $seen['billingo']);
    }

    private function platformAdministrator(): User
    {
        config(['platform.admins' => ['admin@example.com']]);

        return User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => encrypt('secret'),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
