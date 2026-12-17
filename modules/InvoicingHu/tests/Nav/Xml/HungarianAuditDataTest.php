<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav\Xml;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLine;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLineOperation;
use FountainTrade\Invoicing\Contracts\Country\DocumentCorrection;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\TaxAuditDocumentUnbuildable;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;
use FountainTrade\InvoicingHu\Tests\Concerns\BuildsHungarianDrafts;
use FountainTrade\InvoicingHu\Tests\Concerns\ValidatesNavXml;
use FountainTrade\InvoicingHu\Tests\Fakes\ArrayFeatureFlags;
use PHPUnit\Framework\TestCase;

final class HungarianAuditDataTest extends TestCase
{
    use BuildsHungarianDrafts;
    use ValidatesNavXml;

    public function test_a_normal_document_is_exported_as_schema_valid_invoice_data(): void
    {
        $xml = $this->profile()->auditXml($this->issued($this->draft()), false);

        $this->assertValidInvoiceData($xml);
        $this->assertSame('FT-2026/00001', $this->xpath($xml)->evaluate('string(/d:InvoiceData/d:invoiceNumber)'));
    }

    public function test_the_private_buyer_name_and_address_are_exported_only_when_asked_for_and_stay_schema_valid(): void
    {
        $document = $this->issued($this->draft(['buyer' => $this->privateBuyer(['name' => 'Kiss Anna', 'addressLine' => 'Titkos utca 9.'])]));

        $without = $this->profile()->auditXml($document, false);
        $with = $this->profile()->auditXml($document, true);

        $this->assertValidInvoiceData($without);
        $this->assertValidInvoiceData($with);
        $this->assertStringNotContainsString('Kiss Anna', $without);
        $this->assertStringNotContainsString('Titkos utca', $without);
        $this->assertSame('PRIVATE_PERSON', $this->xpath($with)->evaluate('string(//d:customerInfo/d:customerVatStatus)'));
        $this->assertSame('Kiss Anna', $this->xpath($with)->evaluate('string(//d:customerInfo/d:customerName)'));
        $this->assertStringContainsString('Titkos utca 9.', $with);
    }

    public function test_a_corrective_document_is_exported_with_its_reference_and_a_missing_correction_is_refused(): void
    {
        $storno = $this->draft(['type' => InvoiceType::Storno, 'originalInvoiceId' => 5]);
        $correction = new DocumentCorrection(1, [
            new CorrectionLine(3, 1, CorrectionLineOperation::Modify, new InvoiceLineData(3, 'Consulting', '-1', 1000, 2700, -1000, -270, -1270, 'db', 'standard', VatTreatment::Standard)),
        ]);

        $xml = $this->profile()->auditXml($this->issued($storno, 'FT-2026/00002', 'FT-2026/00001', $correction), false);

        $this->assertValidInvoiceData($xml);
        $this->assertSame('FT-2026/00001', $this->xpath($xml)->evaluate('string(//d:invoiceReference/d:originalInvoiceNumber)'));

        $this->expectException(TaxAuditDocumentUnbuildable::class);
        $this->profile()->auditXml($this->issued($storno, 'FT-2026/00002', 'FT-2026/00001'), false);
    }

    public function test_a_document_the_profile_cannot_express_is_refused_with_its_problems(): void
    {
        try {
            $this->profile()->auditXml($this->issued($this->draft(['currencyCode' => 'EUR'])), false);
            $this->fail('The document must not be exported.');
        } catch (TaxAuditDocumentUnbuildable $unbuildable) {
            $this->assertContains('currency_code: foreign_currency_not_supported', $unbuildable->problems);
        }
    }

    private function issued(DocumentDraft $draft, string $number = 'FT-2026/00001', ?string $original = null, ?DocumentCorrection $correction = null): IssuedDocumentData
    {
        return new IssuedDocumentData($draft, $number, CarbonImmutable::parse('2026-12-14'), '1.0.0', hash('sha256', 'payload'), $original, null, null, $correction);
    }

    private function profile(): HungarianInvoiceProfile
    {
        return new HungarianInvoiceProfile(new ArrayFeatureFlags);
    }
}
