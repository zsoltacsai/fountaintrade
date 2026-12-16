<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use FountainTrade\Core\Authorization\PermissionCatalog;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantDefaultCountry;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tenancy\DefaultCountrySettings;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\TestCase;

final class DefaultCountrySettingTest extends TestCase
{
    use InteractsWithAuditLog;
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCountries();
        $this->enableFeature('core.default-country');
        $this->tenant = Tenant::create(['name' => 'Country Store', 'country_code' => 'HU']);
        $this->actAsTenant($this->tenant);
    }

    public function test_the_shipped_platform_defaults_turn_the_setting_on_without_the_tenant_settings_flag(): void
    {
        $shipped = require dirname(__DIR__, 2).'/config/features.php';

        $this->assertContains('core.default-country', $shipped['platform_defaults']);
        $this->assertNotContains('core.tenant-settings', $shipped['platform_defaults']);
    }

    public function test_the_page_is_hidden_while_the_flag_is_off(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->disableFeature('core.default-country');

        $this->actingAs($owner)->get(route('core.default-country.show'))->assertNotFound();
        $this->actingAs($owner)->patchJson(route('core.default-country.update'), ['default_country' => 'AT'])->assertNotFound();
    }

    public function test_it_works_without_the_tenant_settings_flag(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->disableFeature('core.tenant-settings');

        $this->actingAs($owner)
            ->patchJson(route('core.default-country.update'), ['default_country' => 'AT'])
            ->assertOk()
            ->assertJsonPath('default_country', 'AT')
            ->assertJsonPath('effective_default_country', 'AT');

        $this->actingAs($owner)->getJson(route('core.tenant-settings.show'))->assertNotFound();
    }

    public function test_an_owner_sets_the_default_country_and_it_is_audited(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.default-country.update'), ['default_country' => ' at '])
            ->assertOk()
            ->assertJsonPath('default_country', 'AT')
            ->assertJsonPath('company_country', 'HU');

        $this->assertSame('AT', $this->app->make(TenantDefaultCountry::class)->forTenant($this->tenant->id));

        $context = $this->auditContext($this->auditRow('tenant.settings.updated'));

        $this->assertNull($context['previous_default_country']);
        $this->assertSame('AT', $context['default_country']);
    }

    public function test_an_empty_value_clears_the_default(): void
    {
        $this->tenant->forceFill(['settings' => ['default_country' => 'AT', 'locale' => 'hu']])->save();
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.default-country.update'), ['default_country' => ''])
            ->assertOk()
            ->assertJsonPath('default_country', null)
            ->assertJsonPath('effective_default_country', 'HU');

        $this->assertSame('hu', Tenant::query()->findOrFail($this->tenant->id)->settings['locale'] ?? null);

        $context = $this->auditContext($this->auditRow('tenant.settings.updated'));

        $this->assertSame('AT', $context['previous_default_country']);
        $this->assertNull($context['default_country']);
    }

    public function test_an_unknown_malformed_or_missing_value_is_rejected(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        foreach (['ZZ', 'HUN', 'H', '12'] as $value) {
            $this->actingAs($owner)
                ->patchJson(route('core.default-country.update'), ['default_country' => $value])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('default_country');
        }

        $this->actingAs($owner)
            ->patchJson(route('core.default-country.update'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('default_country');

        $this->assertNoAuditRow('tenant.settings.updated');
    }

    public function test_only_users_who_may_manage_settings_can_change_it_but_viewers_can_read_it(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($manager)->patchJson(route('core.default-country.update'), ['default_country' => 'AT'])->assertForbidden();
        $this->actingAs($cashier)->patchJson(route('core.default-country.update'), ['default_country' => 'AT'])->assertForbidden();
        $this->actingAs($manager)->getJson(route('core.default-country.show'))->assertOk();
        $this->actingAs($cashier)->getJson(route('core.default-country.show'))->assertForbidden();

        $this->assertSame('HU', $this->app->make(TenantDefaultCountry::class)->forTenant($this->tenant->id));
        $this->assertNoAuditRow('tenant.settings.updated');
    }

    public function test_the_permission_matrix_matches_the_documentation(): void
    {
        $catalog = $this->app->make(PermissionCatalog::class);

        $this->assertContains('core.settings.manage', $catalog->grantsFor(SystemRole::Owner));
        $this->assertContains('core.settings.view', $catalog->grantsFor(SystemRole::Owner));

        foreach ([SystemRole::Manager, SystemRole::Accountant, SystemRole::Cashier] as $role) {
            $this->assertNotContains('core.settings.manage', $catalog->grantsFor($role), $role->value);
        }

        $this->assertContains('core.settings.view', $catalog->grantsFor(SystemRole::Manager));
        $this->assertContains('core.settings.view', $catalog->grantsFor(SystemRole::Accountant));
        $this->assertNotContains('core.settings.view', $catalog->grantsFor(SystemRole::Cashier));
    }

    public function test_an_accountant_can_read_but_not_change_it(): void
    {
        $accountant = $this->memberWithRole($this->tenant, SystemRole::Accountant);

        $this->actingAs($accountant)->getJson(route('core.default-country.show'))->assertOk();
        $this->actingAs($accountant)->patchJson(route('core.default-country.update'), ['default_country' => 'AT'])->assertForbidden();
    }

    public function test_the_page_lists_the_countries_and_the_current_default(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->tenant->forceFill(['settings' => ['default_country' => 'AT']])->save();

        $this->actingAs($owner)
            ->get(route('core.default-country.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/DefaultCountry')
                ->where('setting.default_country', 'AT')
                ->where('setting.effective_default_country', 'AT')
                ->where('setting.company_country', 'HU')
                ->where('canManage', true)
                ->where('countries', static function (mixed $countries): bool {
                    /** @var list<array{value: string, label: string}> $options */
                    $options = $countries instanceof Collection ? $countries->all() : $countries;
                    $values = array_column($options, 'value');

                    return in_array('HU', $values, true) && in_array('AT', $values, true);
                }));
    }

    public function test_the_service_works_for_a_permitted_user_with_the_flag_on(): void
    {
        $this->actingAs($this->memberWithRole($this->tenant, SystemRole::Owner));

        $settings = $this->app->make(DefaultCountrySettings::class);

        $this->assertNull($settings->current()['default_country']);
        $this->assertSame('DE', $settings->update('de', null)['default_country']);
    }

    public function test_a_direct_service_call_with_the_flag_off_is_denied(): void
    {
        $this->actingAs($this->memberWithRole($this->tenant, SystemRole::Owner));
        $this->disableFeature('core.default-country');

        $this->assertDenied(fn () => $this->app->make(DefaultCountrySettings::class)->current());
        $this->assertDenied(fn () => $this->app->make(DefaultCountrySettings::class)->update('AT', null));
        $this->assertNoAuditRow('tenant.settings.updated');
    }

    public function test_a_direct_service_call_without_the_permission_is_denied(): void
    {
        $this->actingAs($this->memberWithRole($this->tenant, SystemRole::Manager));

        $this->assertDenied(fn () => $this->app->make(DefaultCountrySettings::class)->update('AT', null));
        $this->assertNoAuditRow('tenant.settings.updated');

        $this->actingAs($this->memberWithRole($this->tenant, SystemRole::Cashier));

        $this->assertDenied(fn () => $this->app->make(DefaultCountrySettings::class)->current());
    }

    public function test_a_direct_service_call_without_a_signed_in_user_is_denied(): void
    {
        $this->assertDenied(fn () => $this->app->make(DefaultCountrySettings::class)->update('AT', null));
    }

    public function test_the_service_rejects_an_unknown_country(): void
    {
        $this->actingAs($this->memberWithRole($this->tenant, SystemRole::Owner));

        $this->expectException(InvalidArgumentException::class);

        $this->app->make(DefaultCountrySettings::class)->update('ZZ', null);
    }

    private function assertDenied(callable $call): void
    {
        try {
            $call();
        } catch (AuthorizationException|AccessDeniedHttpException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('The service call was not denied.');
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
