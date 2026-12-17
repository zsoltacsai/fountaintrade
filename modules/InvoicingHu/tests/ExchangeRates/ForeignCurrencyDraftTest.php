<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\ExchangeRates;

use App\Models\User;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesForeignCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ForeignCurrencyDraftTest extends TestCase
{
    use PreparesForeignCurrency;
    use RefreshDatabase;

    public function test_a_euro_draft_stores_the_rate_its_source_and_day_and_the_vat_in_forints(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->seedRates();
        $this->declareBasis($tenantId, 'mnb');

        $invoice = $this->create($owner, '100.00', ['currency_code' => 'EUR', 'fulfillment_date' => '2026-12-14', 'invoice_date' => '2026-12-14'])->assertCreated()->json('invoice');

        $this->assertSame('EUR', $invoice['currency']);
        $this->assertSame([10000, 2700, 12700], [$invoice['net_total'], $invoice['vat_total'], $invoice['gross_total']]);
        $this->assertSame(['368.130000', 'mnb', '2026-12-14'], [$invoice['exchange_rate'], $invoice['exchange_rate_source'], substr((string) $invoice['exchange_rate_date'], 0, 10)]);
        $this->assertSame(9940, $invoice['tax_total_tax_currency']);
    }

    public function test_the_rate_of_a_saturday_fulfilment_is_the_previous_working_day_and_the_stored_day_says_so(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->seedRates();
        $this->declareBasis($tenantId, 'mnb');

        $invoice = $this->create($owner, '100.00', ['currency_code' => 'EUR', 'fulfillment_date' => '2026-12-12'])->assertCreated()->json('invoice');

        $this->assertSame(['368.310000', '2026-12-11'], [$invoice['exchange_rate'], substr((string) $invoice['exchange_rate_date'], 0, 10)]);
    }

    public function test_a_manual_rate_is_stored_with_the_named_source_and_an_official_rate_cannot_be_forced(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'manual');
        $terms = ['currency_code' => 'EUR', 'fulfillment_date' => '2026-12-14', 'exchange_rate' => '371,5', 'exchange_rate_source' => 'OTP Bank eladási árfolyam', 'exchange_rate_date' => '2026-12-14'];

        $invoice = $this->create($owner, '100.00', $terms)->assertCreated()->json('invoice');

        $this->assertSame(['371.500000', 'manual:OTP Bank eladási árfolyam', 10031], [$invoice['exchange_rate'], $invoice['exchange_rate_source'], $invoice['tax_total_tax_currency']]);
        $this->assertRefused($this->create($owner, '100.00', ['currency_code' => 'EUR', 'fulfillment_date' => '2026-12-14']), 'manual_rate_required');
    }

    public function test_without_the_tenant_declaration_or_a_published_rate_no_draft_is_created(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->seedRates();
        $terms = ['currency_code' => 'EUR', 'fulfillment_date' => '2026-12-14'];

        $this->assertRefused($this->create($owner, '100.00', $terms), 'basis_not_declared');

        $this->declareBasis($tenantId, 'mnb');
        $this->assertRefused($this->create($owner, '100.00', [...$terms, 'fulfillment_date' => '2027-03-01']), 'rate_not_published');
        $this->assertSame(0, DB::table('invoicing_invoices')->count());
    }

    public function test_an_unsupported_currency_or_a_tenant_without_the_flag_cannot_issue_in_a_foreign_currency(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'manual');

        $this->assertForeignUnavailable($this->create($owner, '100.00', ['currency_code' => 'JPY']));

        [$unflagged, $other] = $this->foreignTenant(flag: false);
        $this->assertForeignUnavailable($this->create($other, '100.00', ['currency_code' => 'EUR']));
        $this->assertSame(0, DB::table('invoicing_invoices')->count());
    }

    public function test_a_forint_draft_and_a_tenant_whose_own_currency_is_foreign_keep_working_without_a_rate(): void
    {
        [$tenantId, $owner] = $this->foreignTenant(flag: false);

        $forint = $this->create($owner, '1000', ['currency_code' => 'HUF'])->assertCreated()->json('invoice');
        $this->assertSame([null, null], [$forint['exchange_rate'], $forint['tax_total_tax_currency']]);

        DB::table('tenants')->where('id', $tenantId)->update(['currency_code' => 'EUR']);
        $euro = $this->create($owner, '10.00')->assertCreated()->json('invoice');
        $this->assertSame(['EUR', null], [$euro['currency'], $euro['exchange_rate']]);
    }

    public function test_updating_a_draft_re_resolves_the_rate_and_drops_it_when_the_currency_returns_to_forint(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->seedRates();
        $this->declareBasis($tenantId, 'mnb');
        $created = $this->create($owner, '100.00', ['currency_code' => 'EUR', 'fulfillment_date' => '2026-12-14'])->assertCreated()->json('invoice');

        $moved = $this->actingAs($owner)->putJson(route('invoicing.update', ['invoice' => $created['id']]), $this->payload('100.00', ['currency_code' => 'EUR', 'fulfillment_date' => '2026-12-15']))->assertOk()->json('invoice');
        $this->assertSame(['368.080000', 9938], [$moved['exchange_rate'], $moved['tax_total_tax_currency']]);

        $forint = $this->actingAs($owner)->putJson(route('invoicing.update', ['invoice' => $created['id']]), $this->payload('36000', ['currency_code' => 'HUF', 'fulfillment_date' => '2026-12-15']))->assertOk()->json('invoice');
        $this->assertSame(['HUF', null, null], [$forint['currency'], $forint['exchange_rate'], $forint['tax_total_tax_currency']]);
    }

    public function test_the_storno_keeps_the_original_currency_and_rate_with_a_mirrored_forint_vat(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->seedRates();
        $this->declareBasis($tenantId, 'mnb');
        $original = $this->create($owner, '100.00', ['currency_code' => 'EUR', 'fulfillment_date' => '2026-12-14'])->assertCreated()->json('invoice');
        DB::table('invoicing_invoices')->where('id', $original['id'])->update(['status' => 'issued', 'invoice_number' => 'FT-1', 'issued_at' => now()]);

        $storno = $this->actingAs($owner)->postJson(route('invoicing.storno', ['invoice' => $original['id']]))->assertCreated()->json('invoice');

        $this->assertSame(['EUR', '368.130000', -9940, -2700], [$storno['currency'], $storno['exchange_rate'], $storno['tax_total_tax_currency'], $storno['vat_total']]);
    }

    public function test_a_malformed_currency_is_a_field_error_and_the_cause_is_reported_for_the_declaration(): void
    {
        [$tenantId, $owner] = $this->foreignTenant();
        $this->seedRates();

        $this->create($owner, '100.00', ['currency_code' => 'EU'])->assertUnprocessable()->assertJsonValidationErrors('currency_code');
        $this->create($owner, '100.00', ['currency_code' => 'eur', 'fulfillment_date' => '2026-12-14'])->assertUnprocessable()->assertJsonValidationErrors('invoice');

        $this->declareBasis($tenantId, 'mnb');
        $row = $this->create($owner, '100.00', ['currency_code' => 'eur', 'fulfillment_date' => '2026-12-14'])->assertCreated()->json('invoice');
        $this->assertSame(['EUR', 'mnb'], [$row['currency'], $row['exchange_rate_source']]);
    }

    /**
     * @param  array<string, string>  $terms
     * @return TestResponse<JsonResponse>
     */
    private function create(User $owner, string $unitPrice, array $terms = []): TestResponse
    {
        return $this->actingAs($owner)->postJson(route('invoicing.store'), $this->payload($unitPrice, $terms));
    }

    /**
     * @param  array<string, string>  $terms
     * @return array<string, mixed>
     */
    private function payload(string $unitPrice, array $terms = []): array
    {
        return [
            'buyer_name' => 'Kiss Anna',
            'buyer_country_code' => 'HU',
            'buyer_postal_code' => '1051',
            'buyer_city' => 'Budapest',
            'buyer_address_line' => 'Fő utca 1.',
            'lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => $unitPrice, 'vat_rate_bp' => 2700]],
            ...$terms,
        ];
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     */
    private function assertRefused(TestResponse $response, string $cause): void
    {
        $response->assertUnprocessable()->assertJsonValidationErrors('invoice');
        $this->assertStringContainsString(__('invoicing::invoicing.errors.exchange_rate_causes.'.$cause), (string) $response->json('errors.invoice.0'));
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     */
    private function assertForeignUnavailable(TestResponse $response): void
    {
        $response->assertUnprocessable()->assertJsonValidationErrors('invoice');
        $this->assertSame(__('invoicing::invoicing.errors.foreign_currency_unavailable'), $response->json('errors.invoice.0'));
    }
}
