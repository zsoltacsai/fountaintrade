<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CorrectionInvariantsTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.development_issuer.enabled' => true]);
    }

    public function test_a_cancelled_invoice_cannot_get_a_modification_draft(): void
    {
        [$manager, $original] = $this->issuedInvoice();
        $this->actingAs($manager)->postJson(route('invoicing.storno', ['invoice' => $original->id]))->assertCreated();

        $this->actingAs($manager)->postJson(route('invoicing.modification', ['invoice' => $original->id]), $this->invoicePayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice');

        $this->assertSame(0, Invoice::withoutTenantScope()->where('invoice_type', 'modification')->count());
    }

    public function test_only_one_modification_can_be_open_per_invoice_and_it_blocks_the_storno(): void
    {
        [$manager, $original] = $this->issuedInvoice();
        $this->actingAs($manager)->postJson(route('invoicing.modification', ['invoice' => $original->id]), $this->invoicePayload())->assertCreated();

        $this->actingAs($manager)->postJson(route('invoicing.modification', ['invoice' => $original->id]), $this->invoicePayload())
            ->assertUnprocessable()->assertJsonValidationErrors('invoice');
        $this->actingAs($manager)->postJson(route('invoicing.storno', ['invoice' => $original->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('invoice');

        $this->assertSame(1, Invoice::withoutTenantScope()->where('invoice_type', 'modification')->count());
        $this->assertSame(0, Invoice::withoutTenantScope()->where('invoice_type', 'storno')->count());
    }

    public function test_an_invoice_with_an_issued_modification_cannot_be_cancelled_directly(): void
    {
        [$manager, $original] = $this->issuedInvoice();
        $this->actingAs($manager)->postJson(route('invoicing.modification', ['invoice' => $original->id]), $this->invoicePayload())->assertCreated();
        Invoice::withoutTenantScope()->where('invoice_type', 'modification')->update(['status' => 'issued']);

        $this->actingAs($manager)->postJson(route('invoicing.storno', ['invoice' => $original->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('invoice');

        $this->assertSame(0, Invoice::withoutTenantScope()->where('invoice_type', 'storno')->count());
    }

    public function test_the_update_response_shows_the_stored_header_and_totals(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $draft = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)->putJson(route('invoicing.update', ['invoice' => $draft->id]), $this->invoicePayload([
            'buyer_name' => 'Nagy Béla',
            'lines' => [['description' => 'Consulting', 'quantity' => '2', 'unit_price' => '1000', 'vat_rate_bp' => 2700]],
        ]))
            ->assertOk()
            ->assertJsonPath('invoice.buyer_name', 'Nagy Béla')
            ->assertJsonPath('invoice.net_total', 2000)
            ->assertJsonPath('invoice.gross_total', 2540);
    }

    public function test_the_storno_draft_is_dated_by_the_local_day(): void
    {
        [$manager, $original] = $this->issuedInvoice();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 23:30:00', 'UTC'));

        $this->actingAs($manager)->postJson(route('invoicing.storno', ['invoice' => $original->id]))
            ->assertCreated()
            ->assertJsonPath('invoice.invoice_date', '2026-12-16');
    }

    public function test_the_calls_that_reach_a_provider_are_rate_limited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $draft = Invoice::withoutTenantScope()->firstOrFail();

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->actingAs($manager)->postJson(route('invoicing.reconcile', ['invoice' => $draft->id]))->assertStatus(422);
        }

        $this->actingAs($manager)->postJson(route('invoicing.reconcile', ['invoice' => $draft->id]))->assertStatus(429);
    }

    /**
     * @return array{0: User, 1: Invoice}
     */
    private function issuedInvoice(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $original = Invoice::withoutTenantScope()->firstOrFail();
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $original->id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();

        return [$manager, $original->refresh()];
    }
}
