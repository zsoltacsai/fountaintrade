<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Invoices\DraftInvoices;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CorrectionOriginalTenantTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    public function test_another_tenants_invoice_is_never_loaded_as_the_original_of_a_correction(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)->post(route('invoicing.store'), $this->invoicePayload());
        $foreign = Invoice::withoutTenantScope()->firstOrFail();
        Invoice::withoutTenantScope()->whereKey($foreign->id)->update([
            'status' => 'issued',
            'invoice_number' => 'FT-A-1',
            'issued_at' => now(),
            'currency_code' => 'EUR',
            'exchange_rate' => '366.200000',
            'exchange_rate_source' => 'mnb',
            'exchange_rate_date' => '2026-12-14',
        ]);

        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantB);
        $drafts = $this->app->make(DraftInvoices::class);
        $buyer = ['buyer_name' => 'Kiss Anna', 'buyer_country_code' => 'HU', 'buyer_postal_code' => '1051', 'buyer_city' => 'Budapest', 'buyer_address_line' => 'Fő utca 1.'];
        $lines = [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 2700]];

        foreach ([InvoiceType::Modification, InvoiceType::Storno] as $type) {
            try {
                $drafts->create($buyer, $lines, null, $managerB->id, $type, $foreign->id);
                $this->fail('A correction of another tenant invoice must be refused.');
            } catch (InvalidInvoice $invalid) {
                $this->assertSame('original_not_issued', $invalid->reason);
            }
        }

        $this->assertSame(0, Invoice::withoutTenantScope()->where('tenant_id', $tenantB)->count());

        $this->expectException(ModelNotFoundException::class);
        $drafts->createStorno(Invoice::withoutTenantScope()->findOrFail($foreign->id), $managerB->id);
    }
}
