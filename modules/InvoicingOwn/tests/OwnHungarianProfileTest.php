<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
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
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use FountainTrade\InvoicingOwn\Tests\Support\PdfText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

final class OwnHungarianProfileTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_a_hungarian_tenant_cannot_activate_the_own_invoicer_without_the_profile_flag(): void
    {
        [$tenantId, $owner] = $this->readyTenant(null, [$this->hungarianProfile()], false);

        $this->assertActivationRefused('profile_not_enabled', fn () => $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null));
        $this->assertSame(0, OwnInvoicingSetting::query()->count());

        $this->enableFeature('invoicing-hu.profile', FeatureScope::tenant($tenantId));
        $setting = $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);

        $this->assertSame('HU', $setting->profile_country_code);
    }

    public function test_a_tenant_with_another_tenants_flag_is_still_refused(): void
    {
        [, $owner] = $this->readyTenant(null, [$this->hungarianProfile()], false);
        [$otherTenantId] = $this->tenantWithMember();
        $this->enableFeature('invoicing-hu.profile', FeatureScope::tenant($otherTenantId));

        $this->assertActivationRefused('profile_not_enabled', fn () => $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null));
    }

    public function test_the_hungarian_issuance_is_fail_closed_while_the_reporting_is_not_available(): void
    {
        [$tenantId] = $this->readyTenant(null, [$this->hungarianProfile()], false);
        $this->enableFeature('invoicing-hu.profile', FeatureScope::tenant($tenantId));
        $this->activateHungarian($tenantId);
        $provider = $this->provider();
        $invoiceId = $this->insertInvoiceRow($tenantId, 'hu-closed');
        $invoice = $this->hungarianInvoice($invoiceId, $tenantId);

        $this->assertFalse($provider->supportsOperation(InvoiceOperation::Issue));
        $this->assertFalse($provider->isLocallyReady($invoice, InvoiceOperation::Issue, null, $this->credentials()));

        try {
            $provider->issue($invoice, $this->credentials(), 'hu-closed');
            $this->fail('The Hungarian issuance must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('own_issuance_not_ready', $rejected->reason);
        }

        $this->assertSame(0, OwnDocument::query()->count());
    }

    public function test_the_issued_hungarian_document_carries_every_mandatory_datum_in_its_pdf(): void
    {
        [$tenantId] = $this->readyTenant(null, [$this->hungarianProfile()], false);
        $this->enableFeature('invoicing-hu.profile', FeatureScope::tenant($tenantId));
        $this->activateHungarian($tenantId);
        $invoiceId = $this->insertInvoiceRow($tenantId, 'hu-golden');
        $invoice = $this->hungarianInvoice($invoiceId, $tenantId);

        $document = $this->app->make(IssueOwnDocument::class)->issue($invoice, 'hu-golden');
        $text = PdfText::extract((string) $this->provider()->fetchPdf((string) $document->id, $this->credentials()));
        $today = $invoice->invoiceDate?->toDateString();

        foreach ([
            'Számla',
            $document->document_number,
            (string) $today,
            'Eladó Kft.',
            '12345676-2-42',
            '6720 Szeged',
            'Vevő Zrt.',
            '98765434-2-13',
            '1051 Budapest',
            'Tanácsadás',
            'Könyv',
            'db',
            '27',
            '5',
            'átutalás',
            (string) $invoice->fulfillmentDate?->toDateString(),
            (string) $invoice->dueDate?->toDateString(),
        ] as $expected) {
            $this->assertStringContainsString($expected, $text, $expected);
        }

        $this->assertStringNotContainsString('Alanyi adómentes', $text);
    }

    public function test_an_exempt_seller_document_carries_the_legal_text(): void
    {
        [$tenantId] = $this->readyTenant(null, [$this->hungarianProfile()], false);
        $this->enableFeature('invoicing-hu.profile', FeatureScope::tenant($tenantId));
        $this->activateHungarian($tenantId);
        $invoiceId = $this->insertInvoiceRow($tenantId, 'hu-exempt');
        $lines = [new InvoiceLineData(1, 'Tanácsadás', '1', 1000, 0, 1000, 0, 1000, 'db', 'aam', VatTreatment::SubjectExempt)];
        $invoice = $this->hungarianInvoice($invoiceId, $tenantId, ['vatStatus' => 'vat_exempt'], $lines, [1000, 0, 1000]);

        $document = $this->app->make(IssueOwnDocument::class)->issue($invoice, 'hu-exempt');
        $text = PdfText::extract((string) $this->provider()->fetchPdf((string) $document->id, $this->credentials()));

        $this->assertStringContainsString('Alanyi adómentes', $text);
        $this->assertStringContainsString('Áfa tv.', $text);
    }

    public function test_an_out_of_scope_document_is_refused_by_the_profile_with_field_level_details(): void
    {
        [$tenantId] = $this->readyTenant(null, [$this->hungarianProfile()], false);
        $this->enableFeature('invoicing-hu.profile', FeatureScope::tenant($tenantId));
        $this->activateHungarian($tenantId);
        $invoiceId = $this->insertInvoiceRow($tenantId, 'hu-foreign');
        $invoice = $this->hungarianInvoice($invoiceId, $tenantId, [], null, null, ['buyerCountryCode' => 'DE']);

        try {
            $this->app->make(IssueOwnDocument::class)->issue($invoice, 'hu-foreign');
            $this->fail('The foreign buyer must be refused.');
        } catch (OwnIssueRefused $refused) {
            $this->assertSame('invalid_document', $refused->reason);
            $this->assertContains('buyer.country_code:foreign_buyer_not_supported', $refused->details);
        }

        $this->assertSame(0, OwnDocument::query()->count());
    }

    private function activateHungarian(int $tenantId): void
    {
        $owner = User::query()->findOrFail($this->issuingUsers[$tenantId]);
        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);
        $this->app->make(OwnSeriesManager::class)->openSeries($owner->id, 'FT', null, (int) CarbonImmutable::now('Europe/Budapest')->format('Y'), null);
    }

    private function hungarianProfile(): InvoiceCountryProfile
    {
        $profile = $this->app->make('invoicing-hu.profile');
        $this->assertInstanceOf(InvoiceCountryProfile::class, $profile);

        return $profile;
    }

    /**
     * @param  array<string, mixed>  $sellerOverrides
     * @param  list<InvoiceLineData>|null  $lines
     * @param  array{0: int, 1: int, 2: int}|null  $totals
     * @param  array<string, mixed>  $overrides
     */
    private function hungarianInvoice(int $invoiceId, int $tenantId, array $sellerOverrides = [], ?array $lines = null, ?array $totals = null, array $overrides = []): InvoiceData
    {
        $base = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);
        $seller = new InvoiceSellerSnapshot(...array_replace(get_object_vars($base->seller ?? throw new LogicException), ['legalName' => 'Eladó Kft.', 'taxNumber' => '12345676-2-42'], $sellerOverrides));
        $lines ??= [
            new InvoiceLineData(1, 'Tanácsadás', '1', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard),
            new InvoiceLineData(2, 'Könyv', '1', 2000, 500, 2000, 100, 2100, 'db', 'reduced_2', VatTreatment::Reduced),
        ];
        $totals ??= [3000, 370, 3370];

        return new InvoiceData(...array_replace(get_object_vars($base), [
            'seller' => $seller,
            'lines' => $lines,
            'netTotal' => $totals[0],
            'vatTotal' => $totals[1],
            'grossTotal' => $totals[2],
            'buyerName' => 'Vevő Zrt.',
            'buyerTaxNumber' => '98765434-2-13',
            'buyerTaxpayerStatus' => BuyerTaxpayerStatus::DomesticTaxpayer,
            'buyerPostalCode' => '1051',
            'buyerCity' => 'Budapest',
            'buyerAddressLine' => 'Vevő utca 2.',
            'paymentMethod' => 'transfer',
        ], $overrides));
    }

    private function provider(): OwnInvoiceProvider
    {
        $this->app->forgetInstance(OwnInvoiceProvider::class);

        return $this->app->make(OwnInvoiceProvider::class);
    }

    private function credentials(): InvoiceProviderCredentials
    {
        return new InvoiceProviderCredentials('own', []);
    }

    private function assertActivationRefused(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The activation must be refused with '.$reason.'.');
        } catch (ActivationRefused $refused) {
            $this->assertSame($reason, $refused->reason);
        }
    }
}
