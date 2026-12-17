<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\InvoicingOwn\Activation\ActivationRefused;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Documents\IssueOwnDocument;
use FountainTrade\InvoicingOwn\Documents\OwnIssueRefused;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnInvoicingSetting;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use FountainTrade\InvoicingOwn\Tests\Support\PdfText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

final class OwnUnitedStatesProfileTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_an_american_tenant_cannot_activate_the_own_invoicer_without_the_profile_flag(): void
    {
        [$tenantId, $owner] = $this->americanTenant(false);

        try {
            $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);
            $this->fail('The activation must be refused.');
        } catch (ActivationRefused $refused) {
            $this->assertSame('profile_not_enabled', $refused->reason);
        }

        $this->assertSame(0, OwnInvoicingSetting::query()->count());

        $this->enableFeature('invoicing-us.profile', FeatureScope::tenant($tenantId));
        $setting = $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);

        $this->assertSame('US', $setting->profile_country_code);
    }

    public function test_the_settings_page_shows_what_the_system_does_and_does_not_do_for_the_american_profile(): void
    {
        [, $owner] = $this->americanTenant(true);

        $this->actingAs($owner)->getJson(route('invoicing.own.show'))
            ->assertOk()
            ->assertJsonPath('profile.country_code', 'US')
            ->assertJsonPath('profile.assurance', 'document_only')
            ->assertJsonPath('profile.readiness', [])
            ->assertJsonPath('profile.does_not_perform.0', 'No report is made to any tax authority.')
            ->assertJsonPath('profile.does_not_perform.2', 'Determining and fulfilling your tax obligations is your responsibility.');
    }

    public function test_the_issued_document_has_mixed_rate_totals_no_tax_report_and_no_vat_or_authority_wording(): void
    {
        [$tenantId] = $this->americanTenant(true);
        $this->activateAmerican($tenantId);
        $invoice = $this->americanInvoice($this->insertInvoiceRow($tenantId, 'us-golden'), $tenantId);

        $document = $this->app->make(IssueOwnDocument::class)->issue($invoice, 'us-golden');
        $payload = json_decode($document->payload, true, 64, JSON_THROW_ON_ERROR);
        $text = str_replace(["\u{00A0}", "\u{202F}"], ' ', PdfText::extract((string) $this->provider()->fetchPdf((string) $document->id, new InvoiceProviderCredentials('own', []))));

        $this->assertSame(0, DB::table('invoicing_own_tax_reports')->count());
        $this->assertSame('US', $document->profile_country_code);
        $this->assertSame(['sales_tax', 'city_tax'], array_column($payload['vat_summary'], 'vat_rate_code'));
        $this->assertSame([2003, 2000], array_column($payload['vat_summary'], 'net'));
        $this->assertSame([165, 40], array_column($payload['vat_summary'], 'tax'));
        $this->assertSame(4208, $document->gross_total);
        $this->assertArrayNotHasKey('tax_currency', $payload);

        foreach (['Invoice', $document->document_number, 'Acme Supplies LLC', 'Austin', 'TX', '78701', 'Globex Corporation', 'New York', 'Consulting', 'Sales tax', 'City tax', '8.25', '2', '$21.68', '$1.65', '$42.08', 'Tax rate'] as $expected) {
            $this->assertStringContainsString($expected, $text, $expected);
        }

        foreach (['VAT', 'ÁFA', 'NAV', 'Tax number', 'online'] as $forbidden) {
            $this->assertStringNotContainsStringIgnoringCase($forbidden, $text, $forbidden);
        }
    }

    public function test_a_document_outside_the_profile_is_refused_with_field_level_details_and_nothing_is_stored(): void
    {
        [$tenantId] = $this->americanTenant(true);
        $this->activateAmerican($tenantId);
        $invoice = $this->americanInvoice($this->insertInvoiceRow($tenantId, 'us-refused'), $tenantId, [new InvoiceLineData(1, 'Consulting', '1', 1000, 825, 1000, 83, 1083, null, null, VatTreatment::Unclassified)]);

        try {
            $this->app->make(IssueOwnDocument::class)->issue($invoice, 'us-refused');
            $this->fail('The line without a tax name must be refused.');
        } catch (OwnIssueRefused $refused) {
            $this->assertSame('invalid_document', $refused->reason);
            $this->assertContains('lines.1.vat_rate_code:required', $refused->details);
        }

        $this->assertSame(0, OwnDocument::query()->count());
    }

    /**
     * @return array{0: int, 1: User}
     */
    private function americanTenant(bool $withFlag): array
    {
        [$tenantId, $owner] = $this->readyTenant(null, [$this->americanProfile()], false);
        DB::table('tenants')->where('id', $tenantId)->update(['country_code' => 'US', 'currency_code' => 'USD']);
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update([
            'headquarters_country' => 'US',
            'headquarters_state' => 'TX',
            'headquarters_postal_code' => '78701',
            'headquarters_city' => 'Austin',
            'headquarters_street_name' => 'Congress Avenue',
            'headquarters_house_number' => '100',
        ]);

        if ($withFlag) {
            $this->enableFeature('invoicing-us.profile', FeatureScope::tenant($tenantId));
        }

        return [$tenantId, $owner];
    }

    private function activateAmerican(int $tenantId): void
    {
        $owner = User::query()->findOrFail($this->issuingUsers[$tenantId]);
        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);
        $this->app->make(OwnSeriesManager::class)->openSeries($owner->id, 'INV', null, (int) CarbonImmutable::now('Europe/Budapest')->format('Y'), null);
    }

    private function americanProfile(): InvoiceCountryProfile
    {
        $profile = $this->app->make('invoicing-us.profile');
        $this->assertInstanceOf(InvoiceCountryProfile::class, $profile);

        return $profile;
    }

    /**
     * @param  list<InvoiceLineData>|null  $lines
     */
    private function americanInvoice(int $invoiceId, int $tenantId, ?array $lines = null): InvoiceData
    {
        $base = $this->invoiceData(id: $invoiceId, tenantId: $tenantId, currencyCode: 'USD');
        $seller = new InvoiceSellerSnapshot(...array_replace(get_object_vars($base->seller ?? throw new LogicException), [
            'legalName' => 'Acme Supplies LLC',
            'taxNumber' => null,
            'vatStatus' => 'general',
            'countryCode' => 'US',
            'postalCode' => '78701',
            'city' => 'Austin',
            'streetName' => 'Congress Avenue',
            'houseNumber' => '100',
            'state' => 'TX',
        ]));
        $lines ??= [
            new InvoiceLineData(1, 'Consulting', '1', 1001, 825, 1001, 83, 1084, null, 'sales_tax', VatTreatment::Unclassified),
            new InvoiceLineData(2, 'Support', '1', 1002, 825, 1002, 82, 1084, null, 'sales_tax', VatTreatment::Unclassified),
            new InvoiceLineData(3, 'Training', '1', 2000, 200, 2000, 40, 2040, null, 'city_tax', VatTreatment::Unclassified),
        ];

        return new InvoiceData(...array_replace(get_object_vars($base), [
            'seller' => $seller,
            'lines' => $lines,
            'netTotal' => 4003,
            'vatTotal' => 205,
            'grossTotal' => 4208,
            'buyerName' => 'Globex Corporation',
            'buyerTaxNumber' => null,
            'buyerCountryCode' => 'US',
            'buyerPostalCode' => '10001',
            'buyerCity' => 'New York',
            'buyerAddressLine' => '1 Main Street',
            'paymentMethod' => 'transfer',
            'languageCode' => 'en',
        ]));
    }

    private function provider(): OwnInvoiceProvider
    {
        $this->app->forgetInstance(OwnInvoiceProvider::class);

        return $this->app->make(OwnInvoiceProvider::class);
    }
}
