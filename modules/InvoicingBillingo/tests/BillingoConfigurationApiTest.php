<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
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
