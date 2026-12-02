<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BillingoConfigurationApiTest extends TestCase
{
    use InteractsWithInvoiceTenants;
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
}
