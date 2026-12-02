<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\InvoicingBillingo\Tests\Concerns\InteractsWithBillingoTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BillingoConfigurationApiTest extends TestCase
{
    use InteractsWithBillingoTenants;
    use RefreshDatabase;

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
        $invoiceA = $this->createInvoice($tenantA);
        $invoiceB = $this->createInvoice($tenantB);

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
        $invoiceId = $this->createInvoice($tenantId);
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
        $accountantInvoiceId = $this->createInvoice($accountantTenant);
        $this->actAsTenant($accountantTenant);
        $this->actingAs($accountant)->getJson(route('invoicing.billingo.partners.show', ['invoiceId' => $accountantInvoiceId]))->assertForbidden();
        $this->actingAs($accountant)->putJson(route('invoicing.billingo.partners.save', ['invoiceId' => $accountantInvoiceId]), ['partner_id' => '123'])->assertForbidden();
        $this->actingAs($accountant)->deleteJson(route('invoicing.billingo.partners.delete', ['invoiceId' => $accountantInvoiceId]))->assertForbidden();
    }

    private function createInvoice(int $tenantId): int
    {
        return (int) Invoice::query()->create(array_merge($this->invoicePayload(), [
            'tenant_id' => $tenantId,
            'status' => 'draft',
            'currency_code' => 'HUF',
            'net_total' => 1000,
            'vat_total' => 270,
            'gross_total' => 1270,
        ]))->getKey();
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
