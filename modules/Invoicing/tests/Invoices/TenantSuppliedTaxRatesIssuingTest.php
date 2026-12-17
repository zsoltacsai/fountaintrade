<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Fakes\FakeInvoiceProvider;
use FountainTrade\Invoicing\Tests\Fakes\FakeTenantRatesProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

final class TenantSuppliedTaxRatesIssuingTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $rates = Mockery::mock(VatRateResolver::class);
        $rates->shouldReceive('find')->andReturn(new VatRateData('US', 'exempt', 'Exempt', 'Exempt', 0, VatTreatment::SubjectExempt, CarbonImmutable::parse('2026-01-01')));
        $this->app->instance(VatRateResolver::class, $rates);
        FakeInvoiceProvider::$ready = true;
        FakeInvoiceProvider::$preflightInvoice = null;
        FakeInvoiceProvider::$preflightOperation = null;
        FakeInvoiceProvider::$pdfContents = null;
        FakeInvoiceProvider::$issueResult = null;
        FakeInvoiceProvider::$whileIssuing = null;
        config(['invoicing.providers.fake' => FakeInvoiceProvider::class]);
    }

    public function test_a_profile_with_tenant_supplied_rates_issues_lines_the_catalogue_does_not_know(): void
    {
        [$manager, $invoice] = $this->americanDraft(withMarker: true);

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(8))])
            ->assertOk()
            ->assertJsonPath('invoice.status', 'uncertain');

        $this->assertSame(InvoiceStatus::Uncertain, $invoice->refresh()->status);
    }

    public function test_without_the_marker_the_catalogue_still_refuses_an_unknown_rate_and_the_invoice_stays_a_draft(): void
    {
        [$manager, $invoice] = $this->americanDraft(withMarker: false);

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(8))])
            ->assertStatus(422);

        $this->assertSame(InvoiceStatus::Draft, $invoice->refresh()->status);
    }

    public function test_the_marker_of_one_country_does_not_relax_the_checks_of_another_sellers_country(): void
    {
        [$manager, $invoice] = $this->americanDraft(withMarker: true, markerCountry: 'GB');

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(8))])
            ->assertStatus(422);

        $this->assertSame(InvoiceStatus::Draft, $invoice->refresh()->status);
    }

    public function test_a_line_changed_after_drafting_to_an_invalid_rate_is_refused_by_the_profile_at_issuance(): void
    {
        [$manager, $invoice] = $this->americanDraft(withMarker: true);
        DB::table('invoicing_invoice_lines')->where('invoice_id', $invoice->id)->orderBy('id')->limit(1)->update(['vat_rate_basis_points' => 20000]);

        $this->issueAndAssertRefused($manager, $invoice);
    }

    public function test_a_line_without_a_tax_name_changed_after_drafting_is_refused_at_issuance(): void
    {
        [$manager, $invoice] = $this->americanDraft(withMarker: true);
        DB::table('invoicing_invoice_lines')->where('invoice_id', $invoice->id)->orderBy('id')->limit(1)->update(['vat_rate_code' => null]);

        $this->issueAndAssertRefused($manager, $invoice);
    }

    public function test_a_tax_amount_that_differs_from_the_per_rate_calculation_is_refused_at_issuance(): void
    {
        [$manager, $invoice] = $this->americanDraft(withMarker: true);
        $line = DB::table('invoicing_invoice_lines')->where('invoice_id', $invoice->id)->orderBy('id')->first();
        DB::table('invoicing_invoice_lines')->where('id', $line->id)->update(['vat_minor' => $line->vat_minor + 1, 'gross_minor' => $line->gross_minor + 1]);

        $this->issueAndAssertRefused($manager, $invoice);
    }

    public function test_a_profile_that_is_not_ready_for_the_tenant_refuses_the_issuance(): void
    {
        [$manager, $invoice] = $this->americanDraft(withMarker: true, ready: false);

        $this->issueAndAssertRefused($manager, $invoice);
    }

    public function test_the_buyer_state_is_stored_upper_cased_and_a_malformed_one_is_rejected(): void
    {
        [$manager, $invoice] = $this->americanDraft(withMarker: true);

        $this->assertSame('NY', $invoice->buyer_state);
        $this->actingAs($manager)->postJson(route('invoicing.store'), $this->invoicePayload(['buyer_state' => 'N*Y']))->assertUnprocessable()->assertJsonValidationErrors('buyer_state');
    }

    public function test_the_draft_totals_are_the_sum_of_the_tax_per_rate_with_the_tenants_own_rates(): void
    {
        [, $invoice] = $this->americanDraft(withMarker: true);

        $this->assertSame(4003, $invoice->net_total);
        $this->assertSame(165 + 40, $invoice->vat_total);
        $this->assertSame(4208, $invoice->gross_total);
    }

    private function issueAndAssertRefused(User $manager, Invoice $invoice): void
    {
        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(8))])
            ->assertStatus(422);

        $this->assertSame(InvoiceStatus::Draft, $invoice->refresh()->status);
    }

    /**
     * @return array{0: User, 1: Invoice}
     */
    private function americanDraft(bool $withMarker, string $markerCountry = 'US', bool $ready = true): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        DB::table('tenants')->where('id', $tenantId)->update(['country_code' => 'US', 'currency_code' => 'USD']);
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update([
            'headquarters_country' => 'US',
            'headquarters_state' => 'TX',
            'headquarters_postal_code' => '78701',
            'headquarters_city' => 'Austin',
            'headquarters_street_name' => 'Congress Avenue',
        ]);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);

        if ($withMarker) {
            $this->app->instance(InvoiceCountryProfileRegistry::class, $this->registryOf(new FakeTenantRatesProfile($markerCountry, $ready)));
        }

        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'buyer_country_code' => 'US',
            'buyer_state' => 'ny',
            'invoice_date' => '2026-12-02',
            'lines' => [
                ['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '10.01', 'vat_rate_bp' => 825, 'vat_rate_code' => 'sales_tax'],
                ['description' => 'Support', 'quantity' => '1', 'unit_price' => '10.02', 'vat_rate_bp' => 825, 'vat_rate_code' => 'sales_tax'],
                ['description' => 'Training', 'quantity' => '1', 'unit_price' => '20.00', 'vat_rate_bp' => 200, 'vat_rate_code' => 'city_tax'],
            ],
        ]))->assertSessionHasNoErrors();

        return [$manager, Invoice::withoutTenantScope()->firstOrFail()];
    }

    private function registryOf(InvoiceCountryProfile $profile): InvoiceCountryProfileRegistry
    {
        return new readonly class($profile) implements InvoiceCountryProfileRegistry
        {
            public function __construct(private InvoiceCountryProfile $profile) {}

            public function find(string $countryCode): ?InvoiceCountryProfile
            {
                return mb_strtoupper($countryCode) === $this->profile->countryCode() ? $this->profile : null;
            }

            public function all(): array
            {
                return [$this->profile];
            }
        };
    }
}
