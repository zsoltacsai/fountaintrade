<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\InvoicingBillingo\Providers\BillingoInvoiceProvider;
use FountainTrade\InvoicingBillingo\Tests\Concerns\InteractsWithBillingoTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class BillingoConfigurationApiTest extends TestCase
{
    use InteractsWithBillingoTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableFeature('invoicing-billingo.provider');
        config(['invoicing-billingo.installation_id' => 'test-installation']);
    }

    public function test_manager_can_read_and_update_only_the_current_tenant_settings(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->putJson(route('invoicing.billingo.settings.save'), [
            'invoice_block_id' => '101',
            'seller_bank_account_id' => '202',
        ])->assertOk();

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)->getJson(route('invoicing.billingo.settings'))
            ->assertOk()->assertExactJson(['settings' => null]);
        $this->actingAs($managerA)->putJson(route('invoicing.billingo.settings.save'), [
            'invoice_block_id' => '303',
            'seller_bank_account_id' => '404',
        ])->assertOk()->assertJsonPath('settings.invoice_block_id', '303');

        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->getJson(route('invoicing.billingo.settings'))
            ->assertOk()->assertJsonPath('settings.invoice_block_id', '101')
            ->assertJsonPath('settings.seller_bank_account_id', '202');
    }

    public function test_after_the_own_invoicer_launch_every_billingo_entry_point_is_hidden_unless_the_platform_administrator_overrides_it(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->createInvoice($tenantId, $manager);
        $this->enableFeature('invoicing.own-invoicer-live');

        $this->actingAs($manager)->getJson(route('invoicing.billingo.settings'))->assertNotFound();
        $this->actingAs($manager)->putJson(route('invoicing.billingo.settings.save'), ['invoice_block_id' => '1', 'seller_bank_account_id' => '2'])->assertNotFound();
        $this->actingAs($manager)->getJson(route('invoicing.billingo.catalog'))->assertNotFound();
        $this->actingAs($manager)->getJson(route('invoicing.billingo.vat-mappings'))->assertNotFound();
        $this->actingAs($manager)->postJson(route('invoicing.billingo.settings.verify-seller'))->assertNotFound();
        $this->actingAs($manager)->get(route('invoicing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('billingoSettingsUrl', null));

        $this->enableFeature('invoicing.legacy-providers-visible', FeatureScope::tenant((string) $tenantId));

        $this->actingAs($manager)->getJson(route('invoicing.billingo.settings'))->assertOk();
        $this->actingAs($manager)->get(route('invoicing.index'))
            ->assertInertia(fn (Assert $page): Assert => $page->where('billingoSettingsUrl', route('invoicing.billingo.settings')));
    }

    public function test_manager_can_open_the_configuration_page_and_save_settings_with_inertia(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->createInvoice($tenantId, $manager);

        $this->actingAs($manager)
            ->get(route('invoicing.billingo.settings'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('invoicing/billingo/Settings')
                ->where('settings', null)
                ->has('invoices', 1)
                ->where('invoices.0.partner_id', null)
                ->missing('invoices.0.buyer_tax_number'));

        $this->actingAs($manager)->put(route('invoicing.billingo.settings.save'), [
            'invoice_block_id' => '101',
            'seller_bank_account_id' => '202',
        ])->assertRedirect();

        $this->actingAs($manager)->getJson(route('invoicing.billingo.settings'))
            ->assertOk()->assertJsonPath('settings.invoice_block_id', '101');
    }

    public function test_accountant_cannot_read_or_update_billingo_settings(): void
    {
        [$tenantId, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $this->actAsTenant($tenantId);

        $this->actingAs($accountant)->getJson(route('invoicing.billingo.settings'))->assertForbidden();
        $this->actingAs($accountant)->putJson(route('invoicing.billingo.settings.save'), [
            'invoice_block_id' => '101',
            'seller_bank_account_id' => '202',
        ])->assertForbidden();
    }

    public function test_settings_validation_rejects_non_provider_ids(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->putJson(route('invoicing.billingo.settings.save'), [
            'invoice_block_id' => '0',
            'seller_bank_account_id' => '<script>',
        ])->assertUnprocessable()->assertJsonValidationErrors(['invoice_block_id', 'seller_bank_account_id']);
    }

    public function test_manager_can_create_read_and_delete_tenant_scoped_partner_mapping(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $invoiceA = $this->createInvoice($tenantA, $managerA);
        $invoiceB = $this->createInvoice($tenantB, $managerB);

        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->putJson(route('invoicing.billingo.partners.save', ['invoiceId' => $invoiceB]), ['partner_id' => '202'])->assertOk();
        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)->getJson(route('invoicing.billingo.partners.show', ['invoiceId' => $invoiceA]))
            ->assertOk()->assertExactJson(['partner_id' => null]);
        $this->actingAs($managerA)->putJson(route('invoicing.billingo.partners.save', ['invoiceId' => $invoiceA]), ['partner_id' => '101'])
            ->assertOk()->assertExactJson(['partner_id' => '101']);
        $this->actingAs($managerA)->getJson(route('invoicing.billingo.partners.show', ['invoiceId' => $invoiceA]))
            ->assertOk()->assertExactJson(['partner_id' => '101']);
        $this->actingAs($managerA)->deleteJson(route('invoicing.billingo.partners.delete', ['invoiceId' => $invoiceA]))->assertNoContent();
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->getJson(route('invoicing.billingo.partners.show', ['invoiceId' => $invoiceB]))
            ->assertOk()->assertExactJson(['partner_id' => '202']);
    }

    public function test_partner_api_rejects_unknown_invoices_accountants_invalid_ids_and_buyer_data(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $invoiceId = $this->createInvoice($tenantId, $manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->getJson(route('invoicing.billingo.partners.show', ['invoiceId' => 999999]))->assertNotFound();
        $this->actingAs($manager)->putJson(route('invoicing.billingo.partners.save', ['invoiceId' => 999999]), ['partner_id' => '123'])->assertNotFound();
        $this->actingAs($manager)->deleteJson(route('invoicing.billingo.partners.delete', ['invoiceId' => 999999]))->assertNotFound();
        $this->actingAs($manager)->putJson(route('invoicing.billingo.partners.save', ['invoiceId' => $invoiceId]), ['partner_id' => '0'])
            ->assertUnprocessable()->assertJsonValidationErrors(['partner_id']);
        $this->actingAs($manager)->putJson(route('invoicing.billingo.partners.save', ['invoiceId' => $invoiceId]), [
            'partner_id' => '123', 'buyer_name' => 'Injected', 'buyer_tax_number' => '12345678', 'buyer_fingerprint' => str_repeat('a', 64),
        ])->assertUnprocessable()->assertJsonValidationErrors(['buyer_name', 'buyer_tax_number', 'buyer_fingerprint']);

        [$accountantTenant, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $this->actAsTenant($accountantTenant);
        $accountantInvoiceId = 1;
        $this->actingAs($accountant)->getJson(route('invoicing.billingo.partners.show', ['invoiceId' => $accountantInvoiceId]))->assertForbidden();
        $this->actingAs($accountant)->putJson(route('invoicing.billingo.partners.save', ['invoiceId' => $accountantInvoiceId]), ['partner_id' => '123'])->assertForbidden();
        $this->actingAs($accountant)->deleteJson(route('invoicing.billingo.partners.delete', ['invoiceId' => $accountantInvoiceId]))->assertForbidden();
    }

    private function createInvoice(int $tenantId, User $user): int
    {
        $this->actAsTenant($tenantId);
        config(['invoicing.providers.billingo' => BillingoInvoiceProvider::class]);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('billingo', ['api_key' => 'test-api-key']);
        Http::fake(['https://api.billingo.hu/v3/partners/*' => Http::response(['id' => 1, 'name' => 'Kiss Anna'])]);
        $response = $this->actingAs($user)->postJson(route('invoicing.store'), $this->invoicePayload());
        $response->assertCreated();

        return (int) $response->json('invoice.id');
    }

    public function test_vat_mapping_crud_is_authorized_validated_and_tenant_scoped(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);

        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->postJson(route('invoicing.billingo.vat-mappings.create'), [
            'vat_rate_code' => 'HU_STANDARD', 'rate_basis_points' => 2700, 'billingo_vat_code' => '27%',
        ])->assertCreated();

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)->getJson(route('invoicing.billingo.vat-mappings'))
            ->assertOk()->assertExactJson(['mappings' => []]);
        $this->actingAs($managerA)->postJson(route('invoicing.billingo.vat-mappings.create'), [
            'vat_rate_code' => 'HU_STANDARD', 'rate_basis_points' => 2700, 'billingo_vat_code' => '27%',
        ])->assertCreated();
        $this->actingAs($managerA)->getJson(route('invoicing.billingo.vat-mappings'))
            ->assertJsonPath('mappings.0.vat_rate_code', 'HU_STANDARD');
        $this->actingAs($managerA)->deleteJson(route('invoicing.billingo.vat-mappings.delete', ['vatRateCode' => 'HU_STANDARD']))
            ->assertNoContent();

        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->getJson(route('invoicing.billingo.vat-mappings'))
            ->assertJsonPath('mappings.0.billingo_vat_code', '27%');
    }

    public function test_accountant_cannot_manage_vat_mappings_and_invalid_values_are_rejected(): void
    {
        [$tenantId, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $this->actAsTenant($tenantId);
        $this->actingAs($accountant)->getJson(route('invoicing.billingo.vat-mappings'))->assertForbidden();
        $this->actingAs($accountant)->postJson(route('invoicing.billingo.vat-mappings.create'), [])->assertForbidden();

        [$managerTenant, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($managerTenant);
        $this->actingAs($manager)->postJson(route('invoicing.billingo.vat-mappings.create'), [
            'vat_rate_code' => 'BAD VALUE', 'rate_basis_points' => 10001, 'billingo_vat_code' => '<script>',
        ])->assertUnprocessable()->assertJsonValidationErrors(['vat_rate_code', 'rate_basis_points', 'billingo_vat_code']);
    }
}
