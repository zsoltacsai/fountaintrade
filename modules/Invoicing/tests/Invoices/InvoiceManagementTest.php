<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class InvoiceManagementTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get(route('invoicing.index'))->assertRedirect(route('login'));
    }

    public function test_a_manager_sees_an_empty_list_and_can_manage(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('invoicing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('invoicing/Index')
                ->has('invoices', 0)
                ->where('canManage', true)
                ->where('currency', 'HUF'));
    }

    public function test_a_draft_invoice_is_created_with_a_buyer_snapshot_and_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('invoicing.store'), $this->invoicePayload())
            ->assertRedirect(route('invoicing.index'))
            ->assertSessionHasNoErrors();

        $invoice = Invoice::withoutTenantScope()->with('lines')->firstOrFail();

        $this->assertSame($tenantId, $invoice->tenant_id);
        $this->assertSame('draft', $invoice->status->value);
        $this->assertSame('Kiss Anna', $invoice->buyer_name);
        $this->assertSame('HU', $invoice->buyer_country_code);
        $this->assertSame('Budapest', $invoice->buyer_city);
        $this->assertSame('HUF', $invoice->currency_code);
        $this->assertSame(1000, $invoice->net_total);
        $this->assertSame(270, $invoice->vat_total);
        $this->assertSame(1270, $invoice->gross_total);
        $this->assertSame(1, $invoice->lines->count());
        $this->assertSame('Consulting', $invoice->lines->first()->description);

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'invoicing.invoice.drafted',
            'tenant_id' => $tenantId,
            'subject_type' => 'invoicing_invoice',
            'subject_id' => $invoice->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_updating_replaces_the_lines_and_totals_and_is_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)
            ->put(route('invoicing.update', ['invoice' => $invoice->id]), $this->invoicePayload([
                'buyer_name' => 'Nagy Bt.',
                'lines' => [
                    ['description' => 'First', 'quantity' => '2', 'unit_price' => '500', 'vat_rate_bp' => 2700],
                    ['description' => 'Second', 'quantity' => '1', 'unit_price' => '100', 'vat_rate_bp' => 0],
                ],
            ]))
            ->assertRedirect(route('invoicing.index'))
            ->assertSessionHasNoErrors();

        $invoice->refresh()->load('lines');

        $this->assertSame('Nagy Bt.', $invoice->buyer_name);
        $this->assertSame(2, $invoice->lines->count());
        $this->assertSame(1100, $invoice->net_total);
        $this->assertSame(270, $invoice->vat_total);
        $this->assertSame(1370, $invoice->gross_total);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'invoicing.invoice.updated',
            'tenant_id' => $tenantId,
            'subject_id' => $invoice->id,
        ]);
    }

    public function test_a_draft_can_be_deleted_and_the_deletion_is_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)
            ->delete(route('invoicing.destroy', ['invoice' => $invoice->id]))
            ->assertRedirect(route('invoicing.index'));

        $this->assertNull(Invoice::withoutTenantScope()->find($invoice->id));
        $this->assertSame(0, DB::table('invoicing_invoice_lines')->count());
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'invoicing.invoice.deleted',
            'tenant_id' => $tenantId,
        ]);
    }

    public function test_the_country_code_is_normalized_to_upper_case(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('invoicing.store'), $this->invoicePayload(['buyer_country_code' => 'de']))
            ->assertRedirect(route('invoicing.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('DE', Invoice::withoutTenantScope()->value('buyer_country_code'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInvoices(): iterable
    {
        yield 'missing buyer' => [['buyer_name' => ''], 'buyer_name'];
        yield 'missing country' => [['buyer_country_code' => ''], 'buyer_country_code'];
        yield 'country too long' => [['buyer_country_code' => 'HUN'], 'buyer_country_code'];
        yield 'empty lines' => [['lines' => []], 'lines'];
        yield 'line without description' => [['lines' => [[
            'description' => '',
            'quantity' => '1',
            'unit_price' => '100',
            'vat_rate_bp' => 2700,
        ]]], 'lines.0.description'];
        yield 'invalid quantity' => [['lines' => [[
            'description' => 'Line',
            'quantity' => 'abc',
            'unit_price' => '100',
            'vat_rate_bp' => 2700,
        ]]], 'lines.0.quantity'];
        yield 'invalid vat rate' => [['lines' => [[
            'description' => 'Line',
            'quantity' => '1',
            'unit_price' => '100',
            'vat_rate_bp' => 20000,
        ]]], 'lines.0.vat_rate_bp'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidInvoices')]
    public function test_invalid_invoice_input_is_rejected(array $overrides, string $field): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('invoicing.store'), array_replace($this->invoicePayload(), $overrides))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, Invoice::withoutTenantScope()->count());
    }

    public function test_the_draft_list_is_scoped_to_the_tenant(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->post(route('invoicing.store'), $this->invoicePayload(['buyer_name' => 'B buyer']));

        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->getJson(route('invoicing.index'))
            ->assertOk()
            ->assertJsonCount(0, 'invoices');

        $foreignId = (int) Invoice::withoutTenantScope()->value('id');
        $this->actingAs($managerA)
            ->putJson(route('invoicing.update', ['invoice' => $foreignId]), $this->invoicePayload(['buyer_name' => 'Hijacked']))
            ->assertNotFound();
        $this->actingAs($managerA)
            ->deleteJson(route('invoicing.destroy', ['invoice' => $foreignId]))
            ->assertNotFound();

        $this->assertSame('B buyer', Invoice::withoutTenantScope()->value('buyer_name'));
    }

    public function test_the_draft_endpoint_returns_json(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('invoicing.store'), $this->invoicePayload())
            ->assertCreated()
            ->assertJsonPath('invoice.gross_total', 1270)
            ->assertJsonPath('invoice.status', 'draft')
            ->assertJsonCount(1, 'invoice.lines');
    }
}
