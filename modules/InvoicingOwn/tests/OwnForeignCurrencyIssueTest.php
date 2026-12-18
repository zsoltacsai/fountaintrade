<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\TaxAuditDataSource;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Documents\IssueOwnDocument;
use FountainTrade\InvoicingOwn\Documents\OwnIssueRefused;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Reporting\ReportedDocuments;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use FountainTrade\InvoicingOwn\Tests\Support\PdfText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

final class OwnForeignCurrencyIssueTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_a_euro_document_stores_the_rate_and_the_forint_vat_in_its_immutable_payload(): void
    {
        $tenantId = $this->hungarianTenant('mnb');

        $document = $this->app->make(IssueOwnDocument::class)->issue($this->euroInvoice($tenantId, 'eur-payload'), 'eur-payload');
        $payload = json_decode($document->payload, true, 64, JSON_THROW_ON_ERROR);

        $this->assertSame('EUR', $payload['currency']);
        $this->assertEquals(['rate' => '366.200000', 'source' => 'mnb', 'date' => '2026-12-14'], $payload['exchange_rate']);
        $this->assertSame(['code' => 'HUF', 'tax_total' => 102536], $payload['tax_currency']);
        $this->assertSame([98874, 3662], array_column($payload['vat_summary'], 'tax_tax_currency'));
        $this->assertSame(148000, $document->gross_total);
    }

    public function test_the_pdf_shows_the_rate_its_source_and_day_and_the_forint_vat(): void
    {
        $tenantId = $this->hungarianTenant('mnb');
        $document = $this->app->make(IssueOwnDocument::class)->issue($this->euroInvoice($tenantId, 'eur-pdf'), 'eur-pdf');

        $text = PdfText::extract((string) $this->provider()->fetchPdf((string) $document->id, new InvoiceProviderCredentials('own', [])));
        $normalised = str_replace(["\u{00A0}", "\u{202F}"], ' ', $text);

        foreach (['Alkalmazott árfolyam', '366,2', 'MNB', '2026-12-14', 'ÁFA forintban', 'ÁFA összege forintban', '98 874', '3 662', '102 536', 'EUR'] as $expected) {
            $this->assertStringContainsString($expected, $normalised, $expected);
        }
    }

    public function test_the_reported_document_and_the_audit_xml_carry_the_stored_rate(): void
    {
        $tenantId = $this->hungarianTenant('mnb');
        $document = $this->app->make(IssueOwnDocument::class)->issue($this->euroInvoice($tenantId, 'eur-report'), 'eur-report');

        $data = $this->app->make(ReportedDocuments::class)->forAudit(OwnDocument::query()->findOrFail($document->id));

        $this->assertSame(['366.200000', 'mnb', '2026-12-14'], [$data->document->exchangeRate?->rate, $data->document->exchangeRate?->source, $data->document->exchangeRate?->date->toDateString()]);

        $profile = $this->hungarianProfile();
        $this->assertInstanceOf(TaxAuditDataSource::class, $profile);
        $xml = $profile->auditXml($data, true);
        $this->assertStringContainsString('<currencyCode>EUR</currencyCode><exchangeRate>366.200000</exchangeRate>', $xml);
        $this->assertStringContainsString('<invoiceVatAmountHUF>102536.00</invoiceVatAmountHUF>', $xml);
    }

    public function test_an_issued_euro_document_still_builds_its_report_after_the_flag_is_off_and_the_declaration_changed(): void
    {
        $tenantId = $this->hungarianTenant('mnb');
        $document = $this->app->make(IssueOwnDocument::class)->issue($this->euroInvoice($tenantId, 'eur-later'), 'eur-later');

        $this->disableFeature('invoicing-hu.foreign-currency', FeatureScope::tenant($tenantId));
        DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->update(['basis' => 'ecb']);

        $data = $this->app->make(ReportedDocuments::class)->forAudit(OwnDocument::query()->findOrFail($document->id));
        $profile = $this->hungarianProfile();
        $this->assertInstanceOf(TaxAuditDataSource::class, $profile);

        $this->assertStringContainsString('<exchangeRate>366.200000</exchangeRate>', $profile->auditXml($data, true));
        $this->assertStringContainsString('<currencyCode>EUR</currencyCode>', $profile->auditXml($data, false));

        $freshInvoice = $this->euroInvoice($tenantId, 'eur-refused');
        $this->assertRefusedWith('currency_code:foreign_currency_flag_disabled', fn () => $this->app->make(IssueOwnDocument::class)->issue($freshInvoice, 'eur-refused'));
    }

    public function test_a_forint_document_payload_has_no_exchange_rate_block(): void
    {
        $tenantId = $this->hungarianTenant('mnb');
        $invoice = $this->hungarianInvoice($this->insertInvoiceRow($tenantId, 'huf-payload'), $tenantId);

        $document = $this->app->make(IssueOwnDocument::class)->issue($invoice, 'huf-payload');
        $payload = json_decode($document->payload, true, 64, JSON_THROW_ON_ERROR);

        $this->assertArrayNotHasKey('exchange_rate', $payload);
        $this->assertArrayNotHasKey('tax_currency', $payload);
        $this->assertArrayNotHasKey('tax_tax_currency', $payload['vat_summary'][0]);
    }

    public function test_a_euro_invoice_without_a_rate_or_with_a_foreign_basis_is_refused_and_nothing_is_stored(): void
    {
        $tenantId = $this->hungarianTenant('mnb');
        $withoutRate = $this->euroInvoice($tenantId, 'eur-norate', rate: false);

        $this->assertRefusedWith('exchange_rate:required', fn () => $this->app->make(IssueOwnDocument::class)->issue($withoutRate, 'eur-norate'));

        DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->update(['basis' => 'ecb']);
        $mismatch = $this->euroInvoice($tenantId, 'eur-basis');
        $this->assertRefusedWith('exchange_rate_source:basis_not_declared', fn () => $this->app->make(IssueOwnDocument::class)->issue($mismatch, 'eur-basis'));

        DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->delete();
        $undeclared = $this->euroInvoice($tenantId, 'eur-undeclared');
        $this->assertRefusedWith('exchange_rate_source:basis_not_declared', fn () => $this->app->make(IssueOwnDocument::class)->issue($undeclared, 'eur-undeclared'));

        $this->assertSame(0, OwnDocument::query()->count());
    }

    private function hungarianTenant(string $basis): int
    {
        [$tenantId] = $this->readyTenant(null, [$this->hungarianProfile()], false);
        $this->enableFeature('invoicing-hu.profile', FeatureScope::tenant($tenantId));
        $this->enableFeature('invoicing-hu.foreign-currency', FeatureScope::tenant($tenantId));
        DB::table('invoicinghu_exchange_rate_settings')->insert([
            'tenant_id' => $tenantId,
            'basis' => $basis,
            'notified_on' => '2026-01-15',
            'declared_at' => '2026-01-20 10:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $owner = User::query()->findOrFail($this->issuingUsers[$tenantId]);
        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);
        $this->app->make(OwnSeriesManager::class)->openSeries($owner->id, 'FT', null, (int) CarbonImmutable::now('Europe/Budapest')->format('Y'), null);

        return $tenantId;
    }

    private function euroInvoice(int $tenantId, string $key, bool $rate = true): InvoiceData
    {
        return $this->hungarianInvoice($this->insertInvoiceRow($tenantId, $key), $tenantId, [
            'currencyCode' => 'EUR',
            'exchangeRate' => $rate ? '366.200000' : null,
            'exchangeRateSource' => $rate ? 'mnb' : null,
            'exchangeRateDate' => $rate ? CarbonImmutable::parse('2026-12-14') : null,
            'netTotal' => 120000,
            'vatTotal' => 28000,
            'grossTotal' => 148000,
            'lines' => [
                new InvoiceLineData(1, 'Tanácsadás', '1', 100000, 2700, 100000, 27000, 127000, 'db', 'standard', VatTreatment::Standard),
                new InvoiceLineData(2, 'Könyv', '1', 20000, 500, 20000, 1000, 21000, 'db', 'reduced_2', VatTreatment::Reduced),
            ],
        ]);
    }

    private function hungarianProfile(): InvoiceCountryProfile
    {
        $profile = $this->app->make('invoicing-hu.profile');
        $this->assertInstanceOf(InvoiceCountryProfile::class, $profile);

        return $profile;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function hungarianInvoice(int $invoiceId, int $tenantId, array $overrides = []): InvoiceData
    {
        $base = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);
        $seller = new InvoiceSellerSnapshot(...array_replace(get_object_vars($base->seller ?? throw new LogicException), ['legalName' => 'Eladó Kft.', 'taxNumber' => '12345676-2-42']));
        $lines = [
            new InvoiceLineData(1, 'Tanácsadás', '1', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard),
            new InvoiceLineData(2, 'Könyv', '1', 2000, 500, 2000, 100, 2100, 'db', 'reduced_2', VatTreatment::Reduced),
        ];

        return new InvoiceData(...array_replace(get_object_vars($base), [
            'seller' => $seller,
            'lines' => $lines,
            'netTotal' => 3000,
            'vatTotal' => 370,
            'grossTotal' => 3370,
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

    private function assertRefusedWith(string $violation, callable $call): void
    {
        try {
            $call();
            $this->fail('The issuance must be refused.');
        } catch (OwnIssueRefused $refused) {
            $this->assertContains($violation, $refused->details, implode(', ', $refused->details));
        }
    }
}
