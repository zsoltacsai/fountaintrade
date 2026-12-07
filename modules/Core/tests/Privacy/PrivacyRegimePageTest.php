<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class PrivacyRegimePageTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.tenant-settings');
        $this->tenant = Tenant::create(['name' => 'Regime Store', 'country_code' => 'HU']);
        $this->profile($this->tenant);
        $this->actAsTenant($this->tenant);
    }

    public function test_an_owner_sees_the_regime_of_the_workspace_country_with_the_draft_flag(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->get(route('core.tenant-settings.privacy'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/PrivacyRegime')
                ->where('reviewed', false)
                ->where('regime.key', 'eu')
                ->where('regime.country_code', 'HU')
                ->where('regime.request_deadline_days', 30)
                ->where('regime.accounting_retention_years', 8)
                ->where('regime.accounting_retention_verified', true)
                ->where('regime.authority.url', 'https://naih.hu'));
    }

    public function test_the_json_response_carries_the_regime(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->getJson(route('core.tenant-settings.privacy'))
            ->assertOk()
            ->assertJsonPath('regime.key', 'eu')
            ->assertJsonPath('regime.consent_model', 'opt_in')
            ->assertJsonPath('reviewed', false);
    }

    public function test_a_manager_may_view_the_regime(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($manager)->get(route('core.tenant-settings.privacy'))->assertOk();
    }

    public function test_a_cashier_may_not_view_the_regime(): void
    {
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($cashier)->get(route('core.tenant-settings.privacy'))->assertForbidden();
    }

    public function test_a_guest_is_redirected_to_the_login(): void
    {
        $this->get(route('core.tenant-settings.privacy'))->assertRedirect(route('login'));
    }

    public function test_the_page_is_hidden_while_the_flag_is_off(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->disableFeature('core.tenant-settings');

        $this->actingAs($owner)->get(route('core.tenant-settings.privacy'))->assertNotFound();
    }

    public function test_another_tenant_sees_only_its_own_regime(): void
    {
        $other = Tenant::create(['name' => 'London Store', 'country_code' => 'GB']);
        $owner = $this->memberWithRole($other, SystemRole::Owner);
        $this->actAsTenant($other);

        $this->actingAs($owner)
            ->getJson(route('core.tenant-settings.privacy'))
            ->assertOk()
            ->assertJsonPath('regime.key', 'uk')
            ->assertJsonPath('regime.country_code', 'GB');
    }

    private function profile(Tenant $tenant): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenant->id,
            'company_type' => 'kft',
            'legal_name' => 'Test Kft.',
            'vat_status' => 'vat_registered',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Fő',
            'contact_name' => 'Owner',
            'contact_email' => 'contact@example.test',
            'invoice_notification_email' => 'invoices@example.test',
            'timezone' => 'Europe/Budapest',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
