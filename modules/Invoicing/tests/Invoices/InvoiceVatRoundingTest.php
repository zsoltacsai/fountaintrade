<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class InvoiceVatRoundingTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.development_issuer.enabled' => true]);
    }

    /**
     * @return array<string, array{list<array<string, mixed>>, int, int, int, list<int>}>
     */
    public static function invoices(): array
    {
        $line = static fn (string $price, string $quantity = '1', int $rate = 2700): array => [
            'description' => 'Item '.$price.' x '.$quantity,
            'quantity' => $quantity,
            'unit_price' => $price,
            'vat_rate_bp' => $rate,
        ];

        return [
            'three five forint lines at 27 percent' => [[$line('5'), $line('5'), $line('5')], 15, 4, 19, [2, 1, 1]],
            'one line is unchanged' => [[$line('5')], 5, 1, 6, [1]],
            'one line of three pieces' => [[$line('5', '3')], 15, 4, 19, [4]],
            'a zero rate carries no vat' => [[$line('5', '1', 0), $line('5', '1', 0)], 10, 0, 10, [0, 0]],
            'rates are rounded separately' => [[$line('5'), $line('5'), $line('5'), $line('100', '1', 500)], 115, 9, 124, [2, 1, 1, 5]],
            'the remainder goes to the line with the largest fraction' => [[$line('4'), $line('6'), $line('5')], 15, 4, 19, [1, 2, 1]],
            'a line without vat does not shift the vat of a taxed rate' => [[$line('5'), $line('1000', '1', 0), $line('5'), $line('5')], 1015, 4, 1019, [2, 0, 1, 1]],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<int>  $lineVat
     */
    #[DataProvider('invoices')]
    public function test_the_vat_is_rounded_once_per_rate_on_the_net_total_of_that_rate(array $lines, int $net, int $vat, int $gross, array $lineVat): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('invoicing.store'), $this->invoicePayload(['lines' => $lines]))
            ->assertSessionHasNoErrors();

        $invoice = Invoice::withoutTenantScope()->with('lines')->firstOrFail();

        $this->assertSame($net, $invoice->net_total);
        $this->assertSame($vat, $invoice->vat_total);
        $this->assertSame($gross, $invoice->gross_total);
        $this->assertSame($lineVat, $invoice->lines->sortBy('id')->map(static fn ($line): int => $line->vat_total)->values()->all());
        $this->assertSame($invoice->net_total, $invoice->lines->sum('net_total'));
        $this->assertSame($invoice->vat_total, $invoice->lines->sum('vat_total'));
        $this->assertSame($invoice->gross_total, $invoice->lines->sum('gross_total'));

        foreach ($invoice->lines as $storedLine) {
            $this->assertSame($storedLine->net_total + $storedLine->vat_total, $storedLine->gross_total);
        }
    }

    public function test_updating_a_draft_recomputes_the_vat_per_rate(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)
            ->put(route('invoicing.update', ['invoice' => $invoice->id]), $this->invoicePayload([
                'lines' => [
                    ['description' => 'A', 'quantity' => '1', 'unit_price' => '5', 'vat_rate_bp' => 2700],
                    ['description' => 'B', 'quantity' => '1', 'unit_price' => '5', 'vat_rate_bp' => 2700],
                    ['description' => 'C', 'quantity' => '1', 'unit_price' => '5', 'vat_rate_bp' => 2700],
                ],
            ]))
            ->assertSessionHasNoErrors();

        $invoice->refresh();

        $this->assertSame(15, $invoice->net_total);
        $this->assertSame(4, $invoice->vat_total);
        $this->assertSame(19, $invoice->gross_total);
    }

    public function test_lines_with_the_same_rate_but_different_vat_codes_are_rounded_separately(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('invoicing.store'), $this->invoicePayload(['lines' => [
                ['description' => 'A', 'quantity' => '1', 'unit_price' => '5', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'standard'],
                ['description' => 'B', 'quantity' => '1', 'unit_price' => '5', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'other'],
            ]]))
            ->assertSessionHasNoErrors();

        $invoice = Invoice::withoutTenantScope()->with('lines')->firstOrFail();

        $this->assertSame([10, 2, 12], [$invoice->net_total, $invoice->vat_total, $invoice->gross_total]);
        $this->assertSame([1, 1], $invoice->lines->sortBy('id')->map(static fn ($line): int => $line->vat_total)->values()->all());
    }

    public function test_a_remainder_of_many_minor_units_is_spread_deterministically_without_negative_line_vat(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $lines = array_fill(0, 13, ['description' => 'Small item', 'quantity' => '1', 'unit_price' => '3', 'vat_rate_bp' => 2700]);

        foreach ([1, 2] as $_) {
            $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload(['lines' => $lines]))->assertSessionHasNoErrors();
        }

        $distributions = [];

        foreach (Invoice::withoutTenantScope()->with('lines')->orderBy('id')->get() as $invoice) {
            $this->assertSame([39, 11, 50], [$invoice->net_total, $invoice->vat_total, $invoice->gross_total]);
            $vats = $invoice->lines->sortBy('id')->map(static fn ($line): int => $line->vat_total)->values()->all();
            $this->assertSame(11, array_sum($vats));
            $this->assertSame([], array_filter($vats, static fn (int $vat): bool => $vat < 0 || $vat > 1));
            $distributions[] = $vats;
        }

        $this->assertSame($distributions[0], $distributions[1]);
    }

    public function test_the_per_rate_rounding_works_in_a_currency_with_minor_units(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        DB::table('tenants')->where('id', $tenantId)->update(['currency_code' => 'EUR']);
        $this->actAsTenant($tenantId);
        $lines = array_fill(0, 3, ['description' => 'Item', 'quantity' => '1', 'unit_price' => '1.05', 'vat_rate_bp' => 2700]);

        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload(['lines' => $lines]))->assertSessionHasNoErrors();

        $invoice = Invoice::withoutTenantScope()->with('lines')->firstOrFail();

        $this->assertSame('EUR', $invoice->currency_code);
        $this->assertSame([315, 85, 400], [$invoice->net_total, $invoice->vat_total, $invoice->gross_total]);
        $this->assertSame([29, 28, 28], $invoice->lines->sortBy('id')->map(static fn ($line): int => $line->vat_total)->values()->all());
    }

    public function test_a_storno_reverses_the_stored_per_rate_values_of_the_original(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $lines = array_fill(0, 3, ['description' => 'Item', 'quantity' => '1', 'unit_price' => '5', 'vat_rate_bp' => 2700]);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload(['lines' => $lines]))->assertSessionHasNoErrors();
        $original = Invoice::withoutTenantScope()->firstOrFail();
        $this->issue($manager, $original);

        $this->actingAs($manager)->postJson(route('invoicing.storno', ['invoice' => $original->id]))->assertCreated();

        $storno = Invoice::withoutTenantScope()->with('lines')->where('invoice_type', 'storno')->firstOrFail();

        $this->assertSame([-15, -4, -19], [$storno->net_total, $storno->vat_total, $storno->gross_total]);
        $this->assertSame([-2, -1, -1], $storno->lines->sortBy('id')->map(static fn ($line): int => $line->vat_total)->values()->all());
    }

    public function test_a_storno_of_an_invoice_rounded_per_line_keeps_the_values_stored_on_it(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $lines = array_fill(0, 3, ['description' => 'Item', 'quantity' => '1', 'unit_price' => '5', 'vat_rate_bp' => 2700]);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload(['lines' => $lines]))->assertSessionHasNoErrors();
        $original = Invoice::withoutTenantScope()->firstOrFail();
        DB::table('invoicing_invoices')->where('id', $original->id)->update(['vat_total' => 3, 'gross_total' => 18, 'vat_minor' => 3, 'gross_minor' => 18]);
        DB::table('invoicing_invoice_lines')->where('invoice_id', $original->id)->update(['vat_total' => 1, 'gross_total' => 6, 'vat_minor' => 1, 'gross_minor' => 6]);
        $this->issue($manager, $original);

        $this->actingAs($manager)->postJson(route('invoicing.storno', ['invoice' => $original->id]))->assertCreated();

        $storno = Invoice::withoutTenantScope()->with('lines')->where('invoice_type', 'storno')->firstOrFail();

        $this->assertSame([-15, -3, -18], [$storno->net_total, $storno->vat_total, $storno->gross_total]);
        $this->assertSame([-1, -1, -1], $storno->lines->sortBy('id')->map(static fn ($line): int => $line->vat_total)->values()->all());
    }

    private function issue(User $manager, Invoice $invoice): void
    {
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();
    }
}
