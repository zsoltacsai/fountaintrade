<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDefaultCountry;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class TenantDefaultCountryTest extends TestCase
{
    use InteractsWithAuditLog;
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCountries();
        $this->enableFeature('core.tenant-settings');
        $this->tenant = Tenant::create(['name' => 'Country Store', 'country_code' => 'HU']);
        $this->actAsTenant($this->tenant);
    }

    public function test_it_follows_the_company_country_until_a_default_is_set(): void
    {
        $this->assertSame('HU', $this->resolver()->forTenant($this->tenant->id));
        $this->assertSame('HU', $this->resolver()->current());

        $german = Tenant::create(['name' => 'Berlin Store', 'country_code' => 'DE']);

        $this->assertSame('DE', $this->resolver()->forTenant($german->id));
    }

    public function test_a_stored_default_overrides_the_company_country(): void
    {
        $this->tenant->forceFill(['settings' => ['default_country' => 'AT']])->save();

        $this->assertSame('AT', $this->resolver()->forTenant($this->tenant->id));
        $this->assertSame('AT', $this->resolver()->current());
    }

    public function test_an_unknown_stored_default_is_ignored(): void
    {
        $this->tenant->forceFill(['settings' => ['default_country' => 'ZZ']])->save();

        $this->assertSame('HU', $this->resolver()->forTenant($this->tenant->id));
    }

    public function test_without_a_tenant_context_it_falls_back_to_hungary(): void
    {
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame(TenantDefaultCountry::FALLBACK, $this->resolver()->current());
    }

    public function test_the_default_of_another_tenant_is_not_used(): void
    {
        $other = Tenant::create(['name' => 'Other Store', 'country_code' => 'HU']);
        $other->forceFill(['settings' => ['default_country' => 'DE']])->save();

        $this->assertSame('HU', $this->resolver()->forTenant($this->tenant->id));
        $this->assertSame('DE', $this->resolver()->forTenant($other->id));
    }

    public function test_an_owner_sets_the_default_country_and_it_is_audited(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.update'), ['name' => 'Country Store', 'default_country' => 'at'])
            ->assertOk()
            ->assertJsonPath('tenant.default_country', 'AT')
            ->assertJsonPath('tenant.effective_default_country', 'AT');

        $this->assertSame('AT', $this->resolver()->forTenant($this->tenant->id));

        $context = $this->auditContext($this->auditRow('tenant.settings.updated'));

        $this->assertNull($context['previous_default_country']);
        $this->assertSame('AT', $context['default_country']);
    }

    public function test_an_empty_value_clears_the_default_and_the_company_country_applies_again(): void
    {
        $this->tenant->forceFill(['settings' => ['default_country' => 'AT']])->save();
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.update'), ['name' => 'Country Store', 'default_country' => ''])
            ->assertOk()
            ->assertJsonPath('tenant.default_country', null)
            ->assertJsonPath('tenant.effective_default_country', 'HU');

        $context = $this->auditContext($this->auditRow('tenant.settings.updated'));

        $this->assertSame('AT', $context['previous_default_country']);
        $this->assertNull($context['default_country']);
    }

    public function test_a_request_without_the_field_keeps_the_stored_default(): void
    {
        $this->tenant->forceFill(['settings' => ['default_country' => 'AT']])->save();
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.update'), ['name' => 'Renamed Store'])
            ->assertOk();

        $this->assertSame('AT', $this->resolver()->forTenant($this->tenant->id));
    }

    public function test_an_unknown_or_malformed_country_is_rejected(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        foreach (['ZZ', 'HUN', 'H', '12'] as $value) {
            $this->actingAs($owner)
                ->patchJson(route('core.tenant-settings.update'), ['name' => 'Country Store', 'default_country' => $value])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('default_country');
        }

        $this->assertNoAuditRow('tenant.settings.updated');
        $this->assertSame('HU', $this->resolver()->forTenant($this->tenant->id));
    }

    public function test_only_users_who_may_manage_settings_can_change_it(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($manager)
            ->patchJson(route('core.tenant-settings.update'), ['name' => 'Country Store', 'default_country' => 'AT'])
            ->assertForbidden();
        $this->actingAs($cashier)
            ->patchJson(route('core.tenant-settings.update'), ['name' => 'Country Store', 'default_country' => 'AT'])
            ->assertForbidden();

        $this->assertSame('HU', $this->resolver()->forTenant($this->tenant->id));
        $this->assertNoAuditRow('tenant.settings.updated');
    }

    public function test_the_settings_page_lists_the_countries_and_the_current_default(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->tenant->forceFill(['settings' => ['default_country' => 'AT']])->save();

        $this->actingAs($owner)
            ->get(route('core.tenant-settings.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/TenantSettings')
                ->where('tenant.default_country', 'AT')
                ->where('tenant.effective_default_country', 'AT')
                ->where('countries', static function (mixed $countries): bool {
                    /** @var list<array{value: string, label: string}> $options */
                    $options = $countries instanceof Collection ? $countries->all() : $countries;
                    $values = array_column($options, 'value');

                    return in_array('HU', $values, true) && in_array('AT', $values, true);
                }));
    }

    public function test_the_default_country_is_shared_with_every_page(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->tenant->forceFill(['settings' => ['default_country' => 'DE']])->save();

        $this->actingAs($owner)
            ->get(route('core.tenant-settings.show'))
            ->assertInertia(fn (Assert $page) => $page->where('defaultCountry', 'DE'));
    }

    private function resolver(): TenantDefaultCountry
    {
        return $this->app->make(TenantDefaultCountry::class);
    }

    private function seedCountries(): void
    {
        foreach ([
            ['HU', 'Magyarország', 'Hungary', 'HUF', 'hu', 'Europe/Budapest'],
            ['DE', 'Németország', 'Germany', 'EUR', 'de', 'Europe/Berlin'],
            ['AT', 'Ausztria', 'Austria', 'EUR', 'de', 'Europe/Vienna'],
        ] as [$code, $nameHu, $nameEn, $currency, $locale, $timezone]) {
            DB::table('core_countries')->insertOrIgnore([
                'code' => $code,
                'name_hu' => $nameHu,
                'name_en' => $nameEn,
                'default_currency' => $currency,
                'default_locale' => $locale,
                'default_timezone' => $timezone,
                'capability_level' => 'full',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
