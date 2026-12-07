<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Legal;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Legal\DpaAcceptances;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class DataProcessingAgreementPageTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.tenant-settings');
        $this->tenant = Tenant::create(['name' => 'Acme', 'country_code' => 'HU']);
        $this->profile($this->tenant);
        $this->actAsTenant($this->tenant);
    }

    public function test_an_owner_sees_the_agreement_and_may_accept_it(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->get(route('core.tenant-settings.dpa.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/DataProcessingAgreement')
                ->where('acceptance', null)
                ->where('can_accept', true)
                ->where('document.reviewed', false)
                ->where('document.version', '2026-12-07'));
    }

    public function test_the_owner_accepts_the_agreement(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->post(route('core.tenant-settings.dpa.accept'))->assertRedirect();

        $acceptance = $this->app->make(DpaAcceptances::class)->current($this->tenant->id);

        $this->assertNotNull($acceptance);
        $this->assertSame($owner->id, $acceptance->userId);
        $this->assertSame('settings', $acceptance->source);

        $this->actingAs($owner)
            ->get(route('core.tenant-settings.dpa.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can_accept', false)
                ->where('acceptance.version', '2026-12-07'));
    }

    public function test_a_manager_may_view_but_not_accept(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($manager)
            ->get(route('core.tenant-settings.dpa.show'))
            ->assertInertia(fn (Assert $page) => $page->where('can_accept', false));

        $this->actingAs($manager)->postJson(route('core.tenant-settings.dpa.accept'))->assertForbidden();

        $this->assertNull($this->app->make(DpaAcceptances::class)->current($this->tenant->id));
    }

    public function test_a_cashier_may_not_open_the_page(): void
    {
        $cashier = $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($cashier)->get(route('core.tenant-settings.dpa.show'))->assertForbidden();
        $this->actingAs($cashier)->get(route('core.tenant-settings.dpa.download'))->assertForbidden();
    }

    public function test_a_guest_is_redirected_to_the_login(): void
    {
        $this->get(route('core.tenant-settings.dpa.show'))->assertRedirect(route('login'));
    }

    public function test_the_json_response_carries_the_state(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->getJson(route('core.tenant-settings.dpa.show'))
            ->assertOk()
            ->assertJsonPath('can_accept', true)
            ->assertJsonPath('document.version', '2026-12-07')
            ->assertJsonPath('acceptance', null);
    }

    public function test_the_download_is_the_tenant_copy_with_the_acceptance_footer(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->app->make(DpaAcceptances::class)->accept($this->tenant->id, $owner->id, 'hu', DpaAcceptances::SOURCE_SETTINGS);

        $response = $this->actingAs($owner)->get(route('core.tenant-settings.dpa.download'));

        $response->assertOk();
        $this->assertStringContainsString('attachment; filename="data-processing-agreement-2026-12-07.md"', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('text/markdown', (string) $response->headers->get('Content-Type'));
        $content = $response->getContent();
        $this->assertStringStartsWith('> '.__('core::dpa.draft_notice'), (string) $content);
        $this->assertStringContainsString('Acme Kft.', (string) $content);
        $this->assertStringContainsString('SHA-256', (string) $content);
    }

    public function test_the_page_is_hidden_while_the_flag_is_off(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->disableFeature('core.tenant-settings');

        $this->actingAs($owner)->get(route('core.tenant-settings.dpa.show'))->assertNotFound();
    }

    public function test_the_owner_sees_the_banner_until_the_agreement_is_accepted(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->get(route('core.tenant-settings.show'))
            ->assertInertia(fn (Assert $page) => $page->where('dpaBanner.version', '2026-12-07'));

        $this->app->make(DpaAcceptances::class)->accept($this->tenant->id, $owner->id, 'hu', DpaAcceptances::SOURCE_SETTINGS);

        $this->actingAs($owner)
            ->get(route('core.tenant-settings.show'))
            ->assertInertia(fn (Assert $page) => $page->where('dpaBanner', null));
    }

    public function test_a_manager_does_not_see_the_banner(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($manager)
            ->get(route('core.tenant-settings.show'))
            ->assertInertia(fn (Assert $page) => $page->where('dpaBanner', null));
    }

    public function test_another_tenant_sees_only_its_own_agreement(): void
    {
        $other = Tenant::create(['name' => 'London', 'country_code' => 'GB']);
        $this->profile($other, 'London Ltd');
        $owner = $this->memberWithRole($other, SystemRole::Owner);
        $this->actAsTenant($other);

        $this->actingAs($owner)
            ->getJson(route('core.tenant-settings.dpa.show'))
            ->assertOk()
            ->assertJsonPath('acceptance', null);

        $this->assertStringContainsString('London Ltd', (string) $this->actingAs($owner)->get(route('core.tenant-settings.dpa.download'))->getContent());
    }

    private function profile(Tenant $tenant, string $legalName = 'Acme Kft.'): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenant->id,
            'company_type' => 'kft',
            'legal_name' => $legalName,
            'vat_status' => 'vat_registered',
            'headquarters_country' => $tenant->country_code,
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
