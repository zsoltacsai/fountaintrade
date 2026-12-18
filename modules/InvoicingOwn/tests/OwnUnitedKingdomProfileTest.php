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
use FountainTrade\InvoicingOwn\Pdf\OwnDocumentPdf;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use FountainTrade\InvoicingOwn\Tests\Support\PdfText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

final class OwnUnitedKingdomProfileTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_a_british_tenant_cannot_activate_the_own_invoicer_without_the_profile_flag(): void
    {
        [$tenantId, $owner] = $this->britishTenant(false);

        try {
            $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->britishDeclarations(), null, null);
            $this->fail('The activation must be refused.');
        } catch (ActivationRefused $refused) {
            $this->assertSame('profile_not_enabled', $refused->reason);
        }

        $this->assertSame(0, OwnInvoicingSetting::query()->count());

        $this->enableFeature('invoicing-uk.profile', FeatureScope::tenant($tenantId));
        $setting = $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->britishDeclarations(), null, null);

        $this->assertSame('GB', $setting->profile_country_code);
    }

    public function test_the_british_declarations_are_their_own_set_with_the_uk_confirmation_pending_wording(): void
    {
        [, $owner] = $this->britishTenant(true);
        $declarations = $this->britishDeclarations();

        $this->assertContains('profile_confirmation_pending_uk', $declarations);
        $this->assertNotContains('profile_confirmation_pending', $declarations);
        $this->assertNotContains('taxable_person', $declarations);
        $this->assertNotContains('registered_in_online_invoicing', $declarations);

        $this->actingAs($owner)->getJson(route('invoicing.own.show'))->assertOk()->assertJsonPath('declarations', $declarations);

        try {
            $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);
            $this->fail('The Hungarian declarations must be refused.');
        } catch (ActivationRefused $refused) {
            $this->assertSame('declarations_incomplete', $refused->reason);
        }

        $this->actingAs($owner)->postJson(route('invoicing.own.activate'), ['password' => 'password', 'declarations' => $declarations])->assertSuccessful();

        foreach ($declarations as $declaration) {
            foreach (['en', 'hu'] as $locale) {
                $text = (string) trans('invoicing-own::own.declarations.items.'.$declaration, [], $locale);
                $this->assertNotSame('invoicing-own::own.declarations.items.'.$declaration, $text);
                $this->assertStringNotContainsStringIgnoringCase('NAV', $text);
                $this->assertStringNotContainsStringIgnoringCase('online', $text);
            }
        }

        $this->assertStringContainsString('United Kingdom', (string) trans('invoicing-own::own.declarations.items.profile_confirmation_pending_uk', [], 'en'));
        $this->assertStringContainsString('brit adótanácsadó', (string) trans('invoicing-own::own.declarations.items.profile_confirmation_pending_uk', [], 'hu'));
    }

    public function test_the_settings_page_shows_what_the_system_does_and_does_not_do_for_the_british_profile(): void
    {
        [, $owner] = $this->britishTenant(true);

        $this->actingAs($owner)->getJson(route('invoicing.own.show'))
            ->assertOk()
            ->assertJsonPath('profile.country_code', 'GB')
            ->assertJsonPath('profile.assurance', 'document_only')
            ->assertJsonCount(1, 'profile.notices')
            ->assertJsonPath('profile.readiness', [])
            ->assertJsonPath('profile.does_not_perform.0', 'No report is made to HMRC and no Making Tax Digital submission is made.')
            ->assertJsonPath('profile.notices.0', 'This profile follows business convention and has not been confirmed by a UK tax adviser or lawyer. Have the required VAT invoice content and wording confirmed before you rely on it for real invoices.');
    }

    public function test_the_issued_document_has_mixed_rate_vat_totals_no_tax_report_and_no_hungarian_wording(): void
    {
        [$tenantId] = $this->britishTenant(true);
        $this->activateBritish($tenantId);
        $invoice = $this->britishInvoice($this->insertInvoiceRow($tenantId, 'uk-golden'), $tenantId);

        $document = $this->app->make(IssueOwnDocument::class)->issue($invoice, 'uk-golden');
        $payload = json_decode($document->payload, true, 64, JSON_THROW_ON_ERROR);
        $this->app->make(OwnDocumentPdf::class)->complete($document->id);
        $text = str_replace(["\u{00A0}", "\u{202F}"], ' ', PdfText::extract((string) $this->provider()->fetchPdf((string) $document->id, new InvoiceProviderCredentials('own', []))));

        $this->assertSame(0, DB::table('invoicing_own_tax_reports')->count());
        $this->assertSame('GB', $document->profile_country_code);
        $this->assertSame(['standard', 'reduced'], array_column($payload['vat_summary'], 'vat_rate_code'));
        $this->assertSame([2003, 2000], array_column($payload['vat_summary'], 'net'));
        $this->assertSame([401, 100], array_column($payload['vat_summary'], 'tax'));
        $this->assertSame(4504, $document->gross_total);
        $this->assertArrayNotHasKey('tax_currency', $payload);

        foreach (['Invoice', $document->document_number, 'Acme Supplies Ltd', '10 Downing Street, London, SW1A 1AA', 'VAT registration number', 'GB123456789', 'Globex Limited', '1 High Street, Manchester, M1 1AE', 'Consulting', 'Standard', 'Reduced', '20', '5', '£20.03', '£4.01', '£45.04', 'VAT rate', 'VAT summary', 'Date of supply (tax point)'] as $expected) {
            $this->assertStringContainsString($expected, $text, $expected);
        }

        foreach (['ÁFA', 'NAV', 'Tax number', 'online', 'Hungar'] as $forbidden) {
            $this->assertStringNotContainsStringIgnoringCase($forbidden, $text, $forbidden);
        }
    }

    public function test_a_document_that_charges_vat_without_a_vat_number_is_refused_and_nothing_is_stored(): void
    {
        [$tenantId] = $this->britishTenant(true);
        $this->activateBritish($tenantId);
        $invoice = $this->britishInvoice($this->insertInvoiceRow($tenantId, 'uk-refused'), $tenantId, null, ['taxNumber' => null]);

        try {
            $this->app->make(IssueOwnDocument::class)->issue($invoice, 'uk-refused');
            $this->fail('VAT without a VAT number must be refused.');
        } catch (OwnIssueRefused $refused) {
            $this->assertSame('invalid_document', $refused->reason);
            $this->assertContains('seller.tax_number:required_when_vat_charged', $refused->details);
        }

        $this->assertSame(0, OwnDocument::query()->count());
    }

    public function test_a_zero_rated_document_without_a_vat_number_is_issued(): void
    {
        [$tenantId] = $this->britishTenant(true);
        $this->activateBritish($tenantId);
        $lines = [new InvoiceLineData(1, 'Consulting', '1', 1000, 0, 1000, 0, 1000, null, 'zero', VatTreatment::Unclassified)];
        $invoice = $this->britishInvoice($this->insertInvoiceRow($tenantId, 'uk-zero'), $tenantId, $lines, ['taxNumber' => null], 1000, 0, 1000);

        $document = $this->app->make(IssueOwnDocument::class)->issue($invoice, 'uk-zero');

        $this->assertSame(1000, $document->gross_total);
    }

    public function test_issuing_is_refused_when_the_profile_flag_is_switched_off_after_the_activation(): void
    {
        [$tenantId] = $this->britishTenant(true);
        $this->activateBritish($tenantId);
        $invoice = $this->britishInvoice($this->insertInvoiceRow($tenantId, 'uk-flag-off'), $tenantId);
        $this->disableFeature('invoicing-uk.profile', FeatureScope::tenant($tenantId));

        try {
            $this->app->make(IssueOwnDocument::class)->issue($invoice, 'uk-flag-off');
            $this->fail('The issuance must be refused.');
        } catch (OwnIssueRefused $refused) {
            $this->assertSame('profile_not_enabled', $refused->reason);
        }

        $this->assertSame(0, OwnDocument::query()->count());
    }

    public function test_another_tenants_flag_does_not_allow_the_issuance(): void
    {
        [$tenantId] = $this->britishTenant(true);
        $this->activateBritish($tenantId);
        $this->disableFeature('invoicing-uk.profile', FeatureScope::tenant($tenantId));
        [$otherTenantId] = $this->tenantWithMember();
        $this->enableFeature('invoicing-uk.profile', FeatureScope::tenant($otherTenantId));
        $invoice = $this->britishInvoice($this->insertInvoiceRow($tenantId, 'uk-other-flag'), $tenantId);

        try {
            $this->app->make(IssueOwnDocument::class)->issue($invoice, 'uk-other-flag');
            $this->fail('The issuance must be refused.');
        } catch (OwnIssueRefused $refused) {
            $this->assertSame('profile_not_enabled', $refused->reason);
        }
    }

    /**
     * @return array{0: int, 1: User}
     */
    private function britishTenant(bool $withFlag): array
    {
        [$tenantId, $owner] = $this->readyTenant(null, [$this->britishProfile()], false);
        DB::table('tenants')->where('id', $tenantId)->update(['country_code' => 'GB', 'currency_code' => 'GBP']);
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update([
            'headquarters_country' => 'GB',
            'headquarters_postal_code' => 'SW1A 1AA',
            'headquarters_city' => 'London',
            'headquarters_street_name' => 'Downing Street',
            'headquarters_house_number' => '10',
        ]);

        if ($withFlag) {
            $this->enableFeature('invoicing-uk.profile', FeatureScope::tenant($tenantId));
        }

        return [$tenantId, $owner];
    }

    /**
     * @return list<string>
     */
    private function britishDeclarations(): array
    {
        /** @var list<string> $declarations */
        $declarations = config('invoicing-own.declarations_by_country.GB');

        return $declarations;
    }

    private function activateBritish(int $tenantId): void
    {
        $owner = User::query()->findOrFail($this->issuingUsers[$tenantId]);
        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->britishDeclarations(), null, null);
        $this->app->make(OwnSeriesManager::class)->openSeries($owner->id, 'INV', null, (int) CarbonImmutable::now('Europe/Budapest')->format('Y'), null);
    }

    private function britishProfile(): InvoiceCountryProfile
    {
        $profile = $this->app->make('invoicing-uk.profile');
        $this->assertInstanceOf(InvoiceCountryProfile::class, $profile);

        return $profile;
    }

    /**
     * @param  list<InvoiceLineData>|null  $lines
     * @param  array<string, mixed>  $sellerOverrides
     */
    private function britishInvoice(int $invoiceId, int $tenantId, ?array $lines = null, array $sellerOverrides = [], int $net = 4003, int $vat = 501, int $gross = 4504): InvoiceData
    {
        $base = $this->invoiceData(id: $invoiceId, tenantId: $tenantId, currencyCode: 'GBP');
        $seller = new InvoiceSellerSnapshot(...array_replace(get_object_vars($base->seller ?? throw new LogicException), [
            'legalName' => 'Acme Supplies Ltd',
            'taxNumber' => 'GB123456789',
            'euVatNumber' => null,
            'vatStatus' => 'general',
            'countryCode' => 'GB',
            'postalCode' => 'SW1A 1AA',
            'city' => 'London',
            'streetName' => 'Downing Street',
            'houseNumber' => '10',
            'state' => null,
        ], $sellerOverrides));
        $lines ??= [
            new InvoiceLineData(1, 'Consulting', '1', 1001, 2000, 1001, 200, 1201, null, 'standard', VatTreatment::Unclassified),
            new InvoiceLineData(2, 'Support', '1', 1002, 2000, 1002, 201, 1203, null, 'standard', VatTreatment::Unclassified),
            new InvoiceLineData(3, 'Training', '1', 2000, 500, 2000, 100, 2100, null, 'reduced', VatTreatment::Unclassified),
        ];

        return new InvoiceData(...array_replace(get_object_vars($base), [
            'seller' => $seller,
            'lines' => $lines,
            'netTotal' => $net,
            'vatTotal' => $vat,
            'grossTotal' => $gross,
            'buyerName' => 'Globex Limited',
            'buyerTaxNumber' => null,
            'buyerCountryCode' => 'GB',
            'buyerPostalCode' => 'M1 1AE',
            'buyerCity' => 'Manchester',
            'buyerAddressLine' => '1 High Street',
            'buyerState' => null,
            'fulfillmentDate' => CarbonImmutable::parse('2026-12-14'),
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
