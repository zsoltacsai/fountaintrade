<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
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
use FountainTrade\InvoicingOwn\Providers\OwnIssuanceGate;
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
            $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->americanDeclarations(), null, null);
            $this->fail('The activation must be refused.');
        } catch (ActivationRefused $refused) {
            $this->assertSame('profile_not_enabled', $refused->reason);
        }

        $this->assertSame(0, OwnInvoicingSetting::query()->count());

        $this->enableFeature('invoicing-us.profile', FeatureScope::tenant($tenantId));
        $setting = $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->americanDeclarations(), null, null);

        $this->assertSame('US', $setting->profile_country_code);
    }

    public function test_the_activation_declarations_for_an_american_tenant_are_not_hungarian_and_the_hungarian_set_is_refused(): void
    {
        [, $owner] = $this->americanTenant(true);

        $declarations = $this->americanDeclarations();
        $this->assertNotContains('taxable_person', $declarations);
        $this->assertNotContains('registered_in_online_invoicing', $declarations);
        $this->assertContains('profile_confirmation_pending', $declarations);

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
                $this->assertStringNotContainsStringIgnoringCase('online invoicing', $text);
                $this->assertStringNotContainsStringIgnoringCase('online számlázási', $text);
            }
        }
    }

    public function test_the_settings_page_shows_the_unconfirmed_profile_notice_in_both_languages(): void
    {
        [, $owner] = $this->americanTenant(true);

        $this->actingAs($owner)->getJson(route('invoicing.own.show'))
            ->assertOk()
            ->assertJsonPath('profile.notices.0', 'This profile follows business convention and has not been confirmed by a US tax adviser or lawyer. Have the required invoice content and tax wording confirmed before you rely on it for real invoices.');

        $this->assertStringContainsString('amerikai adótanácsadó', (string) trans('invoicing-us::disclosure.notices.confirmation_pending', [], 'hu'));
    }

    public function test_issuing_is_refused_when_the_profile_flag_is_switched_off_after_the_activation(): void
    {
        [$tenantId] = $this->americanTenant(true);
        $this->activateAmerican($tenantId);
        $invoice = $this->americanInvoice($this->insertInvoiceRow($tenantId, 'us-flag-off'), $tenantId);
        $credentials = new InvoiceProviderCredentials('own', []);
        $this->assertTrue($this->provider()->isLocallyReady($invoice, InvoiceOperation::Issue, null, $credentials));

        $this->disableFeature('invoicing-us.profile', FeatureScope::tenant($tenantId));

        $this->assertFalse($this->provider()->isLocallyReady($invoice, InvoiceOperation::Issue, null, $credentials));

        try {
            $this->provider()->issue($invoice, $credentials, 'us-flag-off');
            $this->fail('The issuance must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('own_issuance_not_ready', $rejected->reason);
        }

        try {
            $this->app->make(IssueOwnDocument::class)->issue($invoice, 'us-flag-off');
            $this->fail('The direct service call must be refused.');
        } catch (OwnIssueRefused $refused) {
            $this->assertSame('profile_not_enabled', $refused->reason);
        }

        $this->assertSame(0, OwnDocument::query()->count());
    }

    public function test_the_american_issuance_needs_the_package_and_an_actor_with_the_issue_permission(): void
    {
        [$tenantId] = $this->americanTenant(true);
        $this->activateAmerican($tenantId);
        $credentials = new InvoiceProviderCredentials('own', []);
        $stranger = User::factory()->create();
        $foreign = $this->americanInvoice($this->insertInvoiceRow($tenantId, 'us-stranger'), $tenantId, null, $stranger->id);

        try {
            $this->provider()->issue($foreign, $credentials, 'us-stranger');
            $this->fail('An actor without the permission must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('not_authorized', $rejected->reason);
        }

        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->disableModuleForTenant($tenantId, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantId);
        $invoice = $this->americanInvoice($this->insertInvoiceRow($tenantId, 'us-no-package'), $tenantId);

        try {
            $this->provider()->issue($invoice, $credentials, 'us-no-package');
            $this->fail('A tenant without the package must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('package_not_entitled', $rejected->reason);
        }

        $this->assertSame(0, OwnDocument::query()->count());
    }

    public function test_another_tenants_flag_does_not_allow_the_issuance(): void
    {
        [$tenantId] = $this->americanTenant(true);
        $this->activateAmerican($tenantId);
        $this->disableFeature('invoicing-us.profile', FeatureScope::tenant($tenantId));
        [$otherTenantId] = $this->tenantWithMember();
        $this->enableFeature('invoicing-us.profile', FeatureScope::tenant($otherTenantId));
        $invoice = $this->americanInvoice($this->insertInvoiceRow($tenantId, 'us-other-flag'), $tenantId);

        try {
            $this->app->make(IssueOwnDocument::class)->issue($invoice, 'us-other-flag');
            $this->fail('The issuance must be refused.');
        } catch (OwnIssueRefused $refused) {
            $this->assertSame('profile_not_enabled', $refused->reason);
        }
    }

    public function test_the_settings_page_shows_what_the_system_does_and_does_not_do_for_the_american_profile(): void
    {
        [, $owner] = $this->americanTenant(true);

        $this->actingAs($owner)->getJson(route('invoicing.own.show'))
            ->assertOk()
            ->assertJsonPath('profile.country_code', 'US')
            ->assertJsonPath('profile.assurance', 'document_only')
            ->assertJsonCount(1, 'profile.notices')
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
        $this->app->make(OwnDocumentPdf::class)->complete($document->id);
        $text = str_replace(["\u{00A0}", "\u{202F}"], ' ', PdfText::extract((string) $this->provider()->fetchPdf((string) $document->id, new InvoiceProviderCredentials('own', []))));

        $this->assertSame(0, DB::table('invoicing_own_tax_reports')->count());
        $this->assertSame('US', $document->profile_country_code);
        $this->assertSame(['sales_tax', 'city_tax'], array_column($payload['vat_summary'], 'vat_rate_code'));
        $this->assertSame([2003, 2000], array_column($payload['vat_summary'], 'net'));
        $this->assertSame([165, 40], array_column($payload['vat_summary'], 'tax'));
        $this->assertSame(4208, $document->gross_total);
        $this->assertArrayNotHasKey('tax_currency', $payload);

        foreach (['Invoice', $document->document_number, 'Acme Supplies LLC', 'Austin', 'TX', '78701', 'Globex Corporation', '1 Main Street, New York, NY 10001', 'Consulting', 'Sales tax', 'City tax', '8.25', '2', '$21.68', '$1.65', '$42.08', 'Tax rate'] as $expected) {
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

    /**
     * @return list<string>
     */
    private function americanDeclarations(): array
    {
        /** @var list<string> $declarations */
        $declarations = config('invoicing-own.declarations_by_country.US');

        return $declarations;
    }

    private function activateAmerican(int $tenantId): void
    {
        $owner = User::query()->findOrFail($this->issuingUsers[$tenantId]);
        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->americanDeclarations(), null, null);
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
    private function americanInvoice(int $invoiceId, int $tenantId, ?array $lines = null, ?int $actorId = null): InvoiceData
    {
        $base = $this->invoiceData(id: $invoiceId, tenantId: $tenantId, actorId: $actorId, currencyCode: 'USD');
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
            'buyerState' => 'NY',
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
