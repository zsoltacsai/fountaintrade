<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\InvoiceReportSource;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\InvoiceLine;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithPrivateApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class InvoiceAmountLimitTest extends TestCase
{
    use InteractsWithPrivateApi;
    use RefreshDatabase;

    public function test_the_web_form_rejects_a_line_above_the_limit_with_422_and_stores_nothing(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('invoicing.store'), $this->invoicePayload([
                'lines' => [['description' => 'Big', 'quantity' => '999999999', 'unit_price' => '999999999', 'vat_rate_bp' => 2700]],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lines');

        $this->assertSame(0, Invoice::withoutTenantScope()->count());
    }

    public function test_the_web_form_rejects_an_invoice_whose_total_exceeds_the_limit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $lines = array_fill(0, 50, ['description' => 'Max', 'quantity' => '100', 'unit_price' => '999999999', 'vat_rate_bp' => 2700]);

        $this->actingAs($manager)
            ->postJson(route('invoicing.store'), $this->invoicePayload(['lines' => $lines]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lines');

        $this->assertSame(0, Invoice::withoutTenantScope()->count());
    }

    public function test_a_draft_update_above_the_limit_is_rejected_and_the_draft_is_unchanged(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $invoiceId = (int) $this->actingAs($manager)->postJson(route('invoicing.store'), $this->invoicePayload())->assertCreated()->json('invoice.id');

        $this->actingAs($manager)
            ->putJson(route('invoicing.update', ['invoice' => $invoiceId]), $this->invoicePayload([
                'lines' => [['description' => 'Big', 'quantity' => '999999999', 'unit_price' => '999999999', 'vat_rate_bp' => 2700]],
            ]))
            ->assertUnprocessable();

        $this->assertSame(1000, Invoice::withoutTenantScope()->findOrFail($invoiceId)->net_total);
    }

    public function test_an_invoice_at_the_limit_is_stored_beyond_the_32_bit_range_and_read_back(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($manager)
            ->postJson(route('invoicing.store'), $this->invoicePayload([
                'lines' => [['description' => 'Large', 'quantity' => '100', 'unit_price' => '999999999', 'vat_rate_bp' => 2700]],
            ]))
            ->assertCreated()
            ->assertJsonPath('invoice.net_total', 99999999900)
            ->assertJsonPath('invoice.gross_total', 126999999873);

        $row = DB::table('invoicing_invoices')->where('id', $response->json('invoice.id'))->first();
        $this->assertSame(99999999900, (int) $row->net_minor);
        $this->assertNull($row->net_total);
        $this->assertSame(126999999873, Invoice::withoutTenantScope()->findOrFail((int) $row->id)->gross_total);
        $this->assertSame(99999999900, InvoiceLine::withoutTenantScope()->where('invoice_id', $row->id)->firstOrFail()->net_total);
    }

    public function test_the_private_api_applies_the_same_limit(): void
    {
        $this->enablePrivateApi();
        Queue::fake();
        $access = $this->serviceAccess();
        $lines = array_fill(0, 50, ['description' => 'Max', 'quantity' => '100', 'unit_price' => '999999999', 'vat_rate_bp' => 2700]);

        $this->postJson(self::API.'/invoices', $this->apiPayload(['lines' => $lines]), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed');

        $this->assertSame(0, Invoice::withoutTenantScope()->count());
    }

    public function test_small_amounts_are_written_to_both_the_wide_and_the_legacy_columns(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $id = (int) $this->actingAs($manager)->postJson(route('invoicing.store'), $this->invoicePayload())->assertCreated()->json('invoice.id');

        $row = DB::table('invoicing_invoices')->where('id', $id)->first();
        $this->assertSame([1000, 1000, 270, 270, 1270, 1270], [(int) $row->net_minor, (int) $row->net_total, (int) $row->vat_minor, (int) $row->vat_total, (int) $row->gross_minor, (int) $row->gross_total]);
        $line = DB::table('invoicing_invoice_lines')->where('invoice_id', $id)->first();
        $this->assertSame([1000, 1000, 1000, 1000], [(int) $line->unit_price_net_minor, (int) $line->unit_price_net, (int) $line->net_minor, (int) $line->net_total]);
    }

    public function test_rows_written_before_the_wide_columns_are_read_and_backfilled(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $id = (int) $this->actingAs($manager)->postJson(route('invoicing.store'), $this->invoicePayload())->assertCreated()->json('invoice.id');
        DB::table('invoicing_invoices')->where('id', $id)->update(['net_minor' => null, 'vat_minor' => null, 'gross_minor' => null]);
        DB::table('invoicing_invoice_lines')->where('invoice_id', $id)->update(['unit_price_net_minor' => null, 'net_minor' => null, 'vat_minor' => null, 'gross_minor' => null]);

        $legacy = Invoice::withoutTenantScope()->with('lines')->findOrFail($id);
        $this->assertSame(1270, $legacy->gross_total);
        $this->assertSame(1000, $legacy->lines[0]->unit_price_net);
        DB::table('invoicing_invoices')->where('id', $id)->update(['status' => 'issued', 'issued_at' => now()]);
        $this->assertSame(1270, $this->app->make(InvoiceReportSource::class)->totalsBetween(CarbonImmutable::today(), CarbonImmutable::tomorrow())[0]->grossTotal);

        $this->assertSame(0, Artisan::call('ft:invoicing:backfill-money-columns'));

        $row = DB::table('invoicing_invoices')->where('id', $id)->first();
        $this->assertSame([1000, 270, 1270], [(int) $row->net_minor, (int) $row->vat_minor, (int) $row->gross_minor]);
        $line = DB::table('invoicing_invoice_lines')->where('invoice_id', $id)->first();
        $this->assertSame([1000, 1000, 270, 1270], [(int) $line->unit_price_net_minor, (int) $line->net_minor, (int) $line->vat_minor, (int) $line->gross_minor]);
    }

    public function test_the_report_sums_amounts_beyond_the_32_bit_range(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->postJson(route('invoicing.store'), $this->invoicePayload([
            'lines' => [['description' => 'Large', 'quantity' => '100', 'unit_price' => '999999999', 'vat_rate_bp' => 2700]],
        ]))->assertCreated();

        DB::table('invoicing_invoices')->update(['status' => 'issued', 'issued_at' => now()]);
        $totals = $this->app->make(InvoiceReportSource::class)->totalsBetween(CarbonImmutable::today(), CarbonImmutable::tomorrow())[0];

        $this->assertSame(126999999873, $totals->grossTotal);
    }
}
