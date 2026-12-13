<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Privacy\ExpiredInvoiceAnonymizer;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsCoreVatReferenceData;
use Tests\TestCase;

final class InvoiceCountryFieldsTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;
    use SeedsCoreVatReferenceData;

    public function test_a_draft_without_the_new_fields_keeps_the_old_defaults(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload())->assertSessionHasNoErrors();

        $data = Invoice::withoutTenantScope()->with('lines')->firstOrFail()->toData();

        $this->assertNull($data->buyerEmail);
        $this->assertNull($data->buyerEuVatNumber);
        $this->assertNull($data->buyerTaxpayerStatus);
        $this->assertNull($data->appearance);
        $this->assertFalse($data->cashAccounting);
        $this->assertNull($data->exchangeRate);
        $this->assertNull($data->exchangeRateSource);
        $this->assertNull($data->exchangeRateDate);
    }

    public function test_a_draft_for_a_country_without_a_profile_keeps_its_vat_handling(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->seedCoreVatReferenceData();

        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'buyer_country_code' => 'DE',
            'lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 1900, 'vat_rate_code' => 'standard']],
        ]))->assertSessionHasNoErrors();

        $data = Invoice::withoutTenantScope()->with('lines')->firstOrFail()->toData();

        $this->assertSame('standard', $data->lines[0]->vatRateCode);
        $this->assertSame(VatTreatment::Standard, $data->lines[0]->vatTreatment);
        $this->assertSame(190, $data->vatTotal);
    }

    public function test_the_new_fields_are_stored_on_the_draft_and_exposed_on_the_invoice_data(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload($this->countryFields()))->assertSessionHasNoErrors();

        $data = Invoice::withoutTenantScope()->with('lines')->firstOrFail()->toData();

        $this->assertSame('anna@example.test', $data->buyerEmail);
        $this->assertSame('DE123456789', $data->buyerEuVatNumber);
        $this->assertSame(BuyerTaxpayerStatus::Other, $data->buyerTaxpayerStatus);
        $this->assertSame(InvoiceAppearance::Electronic, $data->appearance);
        $this->assertTrue($data->cashAccounting);
    }

    public function test_the_snapshot_given_to_a_country_profile_never_carries_the_buyer_email(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload($this->countryFields()))->assertSessionHasNoErrors();
        $invoice = Invoice::withoutTenantScope()->with('lines')->firstOrFail();
        Invoice::withoutTenantScope()->whereKey($invoice->id)->update(['seller_snapshot' => json_encode($this->sellerArray(), JSON_THROW_ON_ERROR)]);

        $draft = DocumentDraft::fromInvoice(Invoice::withoutTenantScope()->with('lines')->findOrFail($invoice->id)->toData());

        $this->assertSame('DE123456789', $draft->buyer->euVatNumber);
        $this->assertSame(BuyerTaxpayerStatus::Other, $draft->buyer->taxpayerStatus);
        $this->assertTrue($draft->cashAccounting);
        $this->assertStringNotContainsString('anna@example.test', json_encode($draft, JSON_THROW_ON_ERROR));
    }

    public function test_the_buyer_email_does_not_reach_the_audit_log(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload($this->countryFields()))->assertSessionHasNoErrors();
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        $this->actingAs($manager)->put(route('invoicing.update', ['invoice' => $invoice->id]), $this->invoicePayload($this->countryFields(['buyer_email' => 'other@example.test'])))->assertSessionHasNoErrors();

        $rows = DB::table('core_audit_logs')->where('tenant_id', $tenantId)->get();

        $this->assertGreaterThanOrEqual(2, $rows->count());
        $this->assertStringNotContainsString('example.test', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $invalid
     */
    #[DataProvider('invalidFields')]
    public function test_invalid_new_field_values_are_rejected_on_create_and_update(array $invalid, string $field): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload())->assertSessionHasNoErrors();
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload($invalid))->assertSessionHasErrors($field);
        $this->actingAs($manager)->put(route('invoicing.update', ['invoice' => $invoice->id]), $this->invoicePayload($invalid))->assertSessionHasErrors($field);
        $this->assertSame(1, Invoice::withoutTenantScope()->count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidFields(): array
    {
        return [
            'email' => [['buyer_email' => 'not-an-email'], 'buyer_email'],
            'long email' => [['buyer_email' => str_repeat('a', 250).'@example.test'], 'buyer_email'],
            'eu vat' => [['buyer_eu_vat_number' => '12345678'], 'buyer_eu_vat_number'],
            'status' => [['buyer_taxpayer_status' => 'company'], 'buyer_taxpayer_status'],
            'appearance' => [['appearance' => 'fax'], 'appearance'],
            'cash accounting' => [['cash_accounting' => 'maybe'], 'cash_accounting'],
        ];
    }

    public function test_an_update_keeps_the_document_level_fields_that_it_does_not_mention(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload($this->countryFields()))->assertSessionHasNoErrors();
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)->put(route('invoicing.update', ['invoice' => $invoice->id]), $this->invoicePayload())->assertSessionHasNoErrors();

        $stored = Invoice::withoutTenantScope()->firstOrFail();
        $this->assertSame(InvoiceAppearance::Electronic, $stored->appearance);
        $this->assertTrue($stored->cash_accounting);
        $this->assertNull($stored->buyer_email);
    }

    public function test_the_expiry_anonymizer_clears_the_buyer_email_and_eu_vat_number(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload($this->countryFields()))->assertSessionHasNoErrors();

        $outcome = $this->app->make(ExpiredInvoiceAnonymizer::class)->anonymizeBefore($tenantId, CarbonImmutable::now()->addYear());

        $stored = Invoice::withoutTenantScope()->firstOrFail();
        $this->assertSame(1, $outcome->anonymized);
        $this->assertNull($stored->buyer_email);
        $this->assertNull($stored->buyer_eu_vat_number);
        $this->assertSame(ExpiredInvoiceAnonymizer::MARKER, $stored->buyer_name);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function countryFields(array $overrides = []): array
    {
        return array_replace([
            'buyer_email' => 'anna@example.test',
            'buyer_eu_vat_number' => 'DE123456789',
            'buyer_taxpayer_status' => 'other',
            'appearance' => 'electronic',
            'cash_accounting' => true,
        ], $overrides);
    }

    /**
     * @return array<string, string|int|null>
     */
    private function sellerArray(): array
    {
        return [
            'legalName' => 'Seller Kft.', 'shortName' => null, 'companyType' => 'limited_company',
            'taxNumber' => '12345678-2-42', 'groupTaxNumber' => null, 'euVatNumber' => null,
            'registrationNumber' => null, 'statisticalCode' => null, 'vatStatus' => 'standard',
            'countryCode' => 'HU', 'postalCode' => '1051', 'city' => 'Budapest', 'streetName' => 'Fő',
            'streetType' => 'utca', 'houseNumber' => '1', 'state' => null, 'mailingAddress' => null,
            'bankName' => null, 'bankAccount' => null, 'iban' => null, 'swift' => null,
            'defaultPaymentMethod' => 'transfer', 'defaultPaymentTermsDays' => 8,
        ];
    }
}
