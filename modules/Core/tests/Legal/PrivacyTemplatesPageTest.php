<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Legal;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequests;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestType;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class PrivacyTemplatesPageTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.tenant-settings');
        $this->enableFeature('core.privacy-requests');
        $this->tenant = Tenant::create(['name' => 'Acme', 'country_code' => 'HU']);
        $this->profile($this->tenant, 'Acme Kft.');
        $this->actAsTenant($this->tenant);
    }

    public function test_an_owner_sees_the_three_templates_filled_with_the_company_details(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->get(route('core.tenant-settings.privacy-templates.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('core/PrivacyTemplates')
                ->has('templates', 3)
                ->where('templates.0.key', 'customer_privacy_notice')
                ->where('templates.1.key', 'processing_record')
                ->where('templates.2.key', 'request_responses')
                ->where('templates.0.reviewed', false)
                ->where('templates.0.version', '2026-12-09'));

        $this->actingAs($owner)
            ->getJson(route('core.tenant-settings.privacy-templates.index'))
            ->assertOk()
            ->assertJsonCount(3, 'templates');
    }

    public function test_the_download_is_a_markdown_draft_with_the_company_name(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $response = $this->actingAs($owner)->get(route('core.tenant-settings.privacy-templates.download', 'customer_privacy_notice'));

        $response->assertOk();
        $this->assertStringContainsString('attachment; filename="customer_privacy_notice-2026-12-09.md"', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('text/markdown', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $content = (string) $response->getContent();
        $this->assertStringStartsWith('> '.__('core::templates.download.draft_line'), $content);
        $this->assertStringContainsString('Acme Kft.', $content);
        $this->assertStringNotContainsString('{{', $content);
    }

    public function test_a_reviewed_download_has_no_draft_line(): void
    {
        config(['legal.reviewed' => true]);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $content = (string) $this->actingAs($owner)->get(route('core.tenant-settings.privacy-templates.download', 'processing_record'))->getContent();

        $this->assertStringNotContainsString(__('core::templates.download.draft_line'), $content);
    }

    public function test_an_unknown_template_is_not_found(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->get('/app/settings/tenant/privacy-templates/dpa')->assertNotFound();
    }

    public function test_only_the_owner_may_use_the_templates(): void
    {
        foreach ([SystemRole::Manager, SystemRole::Cashier, SystemRole::Accountant] as $role) {
            $member = $this->memberWithRole($this->tenant, $role);

            $this->actingAs($member)->get(route('core.tenant-settings.privacy-templates.index'))->assertForbidden();
            $this->actingAs($member)->get(route('core.tenant-settings.privacy-templates.download', 'processing_record'))->assertForbidden();
        }
    }

    public function test_a_guest_is_redirected_to_the_login(): void
    {
        $this->get(route('core.tenant-settings.privacy-templates.index'))->assertRedirect(route('login'));
    }

    public function test_the_page_is_hidden_while_the_flag_is_off(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->disableFeature('core.tenant-settings');

        $this->actingAs($owner)->get(route('core.tenant-settings.privacy-templates.index'))->assertNotFound();
    }

    public function test_the_response_letters_of_a_request_are_filled_from_it(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $request = $this->app->make(PrivacyRequests::class)->open($this->tenant->id, PrivacyRequestType::Access, 'customer', 7, 'email', $owner->id);

        $response = $this->actingAs($owner)->get(route('core.privacy-requests.response-letters', $request->id));

        $response->assertOk();
        $this->assertStringContainsString('privacy-request-'.$request->id.'-response-letters.md', (string) $response->headers->get('Content-Disposition'));
        $content = (string) $response->getContent();
        $this->assertStringContainsString('#'.$request->id, $content);
        $this->assertStringContainsString($request->dueAt->toDateString(), $content);
        $this->assertStringContainsString('Acme Kft.', $content);
        $this->assertStringNotContainsString('{{', $content);
    }

    public function test_the_response_letters_of_another_tenant_are_not_found(): void
    {
        $other = Tenant::create(['name' => 'Other', 'country_code' => 'HU']);
        $this->profile($other, 'Other Kft.');
        $foreign = $this->app->make(PrivacyRequests::class)->open($other->id, PrivacyRequestType::Access, 'customer', 7, 'email');
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->get(route('core.privacy-requests.response-letters', $foreign->id))->assertNotFound();
        $this->actingAs($owner)->get(route('core.privacy-requests.response-letters', 99999))->assertNotFound();
    }

    public function test_a_manager_may_not_download_the_response_letters(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $request = $this->app->make(PrivacyRequests::class)->open($this->tenant->id, PrivacyRequestType::Access, 'customer', 7, 'email', $owner->id);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($manager)->get(route('core.privacy-requests.response-letters', $request->id))->assertForbidden();
    }

    private function profile(Tenant $tenant, string $legalName): void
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
