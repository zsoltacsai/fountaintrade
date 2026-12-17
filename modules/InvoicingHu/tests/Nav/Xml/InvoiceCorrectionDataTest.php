<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav\Xml;

use DOMXPath;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLine;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLineOperation;
use FountainTrade\Invoicing\Contracts\Country\DocumentCorrection;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingHu\Nav\Xml\InvoiceDataBuilder;
use FountainTrade\InvoicingHu\Nav\Xml\InvoiceDataUnbuildable;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;
use FountainTrade\InvoicingHu\Tests\Concerns\BuildsHungarianDrafts;
use FountainTrade\InvoicingHu\Tests\Concerns\ValidatesNavXml;
use FountainTrade\InvoicingHu\Tests\Fakes\ArrayFeatureFlags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvoiceCorrectionDataTest extends TestCase
{
    use BuildsHungarianDrafts;
    use ValidatesNavXml;

    public function test_a_storno_numbers_its_lines_from_one_and_references_the_continued_chain_numbers_with_opposite_signs(): void
    {
        $xml = $this->builder()->buildCorrection($this->stornoDraft(), 'FT-2026/00002', 'FT-2026/00001', $this->stornoCorrection());
        $xpath = $this->xpath($xml);

        $this->assertValidInvoiceData($xml);
        $this->assertSame('FT-2026/00002', $xpath->evaluate('string(/d:InvoiceData/d:invoiceNumber)'));
        $this->assertSame('FT-2026/00001', $xpath->evaluate('string(//d:invoiceReference/d:originalInvoiceNumber)'));
        $this->assertSame('false', $xpath->evaluate('string(//d:invoiceReference/d:modifyWithoutMaster)'));
        $this->assertSame('1', $xpath->evaluate('string(//d:invoiceReference/d:modificationIndex)'));
        $this->assertSame(['1', '2'], $this->texts($xpath, '//d:line/d:lineNumber'));
        $this->assertSame(['3', '4'], $this->texts($xpath, '//d:line/d:lineModificationReference/d:lineNumberReference'));
        $this->assertSame(['CREATE', 'CREATE'], $this->texts($xpath, '//d:line/d:lineModificationReference/d:lineOperation'));
        $this->assertSame(['-1', '-1'], $this->texts($xpath, '//d:line/d:quantity'));
        $this->assertSame(['true', 'true'], $this->texts($xpath, '//d:line/d:lineExpressionIndicator'));
        $this->assertSame(['-1000.00', '-2000.00'], $this->texts($xpath, '//d:line//d:lineNetAmount'));
        $this->assertSame('-3000.00', $xpath->evaluate('string(//d:summaryNormal/d:invoiceNetAmount)'));
        $this->assertSame('-370.00', $xpath->evaluate('string(//d:summaryNormal/d:invoiceVatAmount)'));
        $this->assertSame('-3370.00', $xpath->evaluate('string(//d:summaryGrossData/d:invoiceGrossAmount)'));
        $this->assertSame(2, $this->xpathInt($xpath, 'count(//d:summaryByVatRate)'));
    }

    public function test_the_second_modification_carries_index_two_and_numbers_its_lines_from_one_with_chain_references(): void
    {
        $correction = new DocumentCorrection(2, [
            new CorrectionLine(4, 1, CorrectionLineOperation::Modify, new InvoiceLineData(4, 'Consulting', '2', 1000, 2700, 2000, 540, 2540, 'db', 'standard', VatTreatment::Standard)),
            new CorrectionLine(5, 5, CorrectionLineOperation::Create, new InvoiceLineData(5, 'Binding', '1', 500, 2700, 500, 135, 635, 'db', 'standard', VatTreatment::Standard)),
        ]);

        $xml = $this->builder()->buildCorrection($this->modificationDraft(), 'FT-2026/00004', 'FT-2026/00001', $correction);
        $xpath = $this->xpath($xml);

        $this->assertValidInvoiceData($xml);
        $this->assertSame('2', $xpath->evaluate('string(//d:invoiceReference/d:modificationIndex)'));
        $this->assertSame(['1', '2'], $this->texts($xpath, '//d:line/d:lineNumber'));
        $this->assertSame(['4', '5'], $this->texts($xpath, '//d:line/d:lineModificationReference/d:lineNumberReference'));
        $this->assertSame(['CREATE', 'CREATE'], $this->texts($xpath, '//d:line/d:lineModificationReference/d:lineOperation'));
        $this->assertSame('2500.00', $xpath->evaluate('string(//d:summaryNormal/d:invoiceNetAmount)'));
        $this->assertSame('675.00', $xpath->evaluate('string(//d:summaryNormal/d:invoiceVatAmount)'));
    }

    public function test_a_line_that_is_not_quantity_times_unit_price_is_sent_without_quantity_fields(): void
    {
        $correction = new DocumentCorrection(1, [
            new CorrectionLine(3, 1, CorrectionLineOperation::Modify, new InvoiceLineData(3, 'Consulting', '0', 1200, 2700, 200, 54, 254, 'db', 'standard', VatTreatment::Standard)),
        ]);

        $xml = $this->builder()->buildCorrection($this->modificationDraft(), 'FT-2026/00002', 'FT-2026/00001', $correction);
        $xpath = $this->xpath($xml);

        $this->assertValidInvoiceData($xml);
        $this->assertSame('false', $xpath->evaluate('string(//d:line/d:lineExpressionIndicator)'));
        $this->assertSame(0, $this->xpathInt($xpath, 'count(//d:line/d:quantity)'));
        $this->assertSame(0, $this->xpathInt($xpath, 'count(//d:line/d:unitPrice)'));
        $this->assertSame(0, $this->xpathInt($xpath, 'count(//d:line/d:unitOfMeasure)'));
        $this->assertSame('200.00', $xpath->evaluate('string(//d:line//d:lineNetAmount)'));
    }

    public function test_a_private_person_buyer_has_no_name_or_address_in_a_corrective_document(): void
    {
        $draft = $this->stornoDraft(['buyer' => $this->privateBuyer(['name' => 'Kiss Anna', 'addressLine' => 'Titkos utca 9.'])]);

        $xml = $this->builder()->buildCorrection($draft, 'FT-2026/00002', 'FT-2026/00001', $this->stornoCorrection());

        $this->assertValidInvoiceData($xml);
        $this->assertStringNotContainsString('Kiss', $xml);
        $this->assertStringNotContainsString('Titkos', $xml);
    }

    /**
     * @return array<string, array{callable(self): DocumentDraft, callable(): DocumentCorrection, string}>
     */
    public static function unbuildable(): array
    {
        $line = static fn (int $number, string $quantity = '-1', int $net = -1000, int $vat = -270, int $gross = -1270): InvoiceLineData => new InvoiceLineData($number, 'Consulting', $quantity, 1000, 2700, $net, $vat, $gross, 'db', 'standard', VatTreatment::Standard);

        return [
            'normal document with correction' => [static fn (self $t): DocumentDraft => $t->draft(), static fn (): DocumentCorrection => new DocumentCorrection(1, [new CorrectionLine(3, 1, CorrectionLineOperation::Modify, $line(3))]), 'type: invoice_type_not_supported'],
            'index below one' => [static fn (self $t): DocumentDraft => $t->stornoDraft(), static fn (): DocumentCorrection => new DocumentCorrection(0, [new CorrectionLine(3, 1, CorrectionLineOperation::Modify, $line(3))]), 'modification_index: invalid'],
            'no lines' => [static fn (self $t): DocumentDraft => $t->stornoDraft(), static fn (): DocumentCorrection => new DocumentCorrection(1, []), 'correction.lines: required'],
            'numbers not increasing' => [static fn (self $t): DocumentDraft => $t->stornoDraft(), static fn (): DocumentCorrection => new DocumentCorrection(1, [new CorrectionLine(4, 1, CorrectionLineOperation::Modify, $line(4)), new CorrectionLine(4, 2, CorrectionLineOperation::Modify, $line(4))]), 'correction.4: line_number_not_increasing'],
            'created line referring elsewhere' => [static fn (self $t): DocumentDraft => $t->stornoDraft(), static fn (): DocumentCorrection => new DocumentCorrection(1, [new CorrectionLine(3, 1, CorrectionLineOperation::Create, $line(3))]), 'correction.3: created_line_reference_mismatch'],
            'line that does not add up' => [static fn (self $t): DocumentDraft => $t->stornoDraft(), static fn (): DocumentCorrection => new DocumentCorrection(1, [new CorrectionLine(3, 1, CorrectionLineOperation::Modify, $line(3, gross: -1271))]), 'correction.3: amounts_do_not_add_up'],
        ];
    }

    /**
     * @param  callable(self): DocumentDraft  $draft
     * @param  callable(): DocumentCorrection  $correction
     */
    #[DataProvider('unbuildable')]
    public function test_a_correction_the_builder_cannot_express_never_produces_xml(callable $draft, callable $correction, string $problem): void
    {
        try {
            $this->builder()->buildCorrection($draft($this), 'FT-2026/00002', 'FT-2026/00001', $correction());
            $this->fail('The correction must not be expressed as NAV invoice data.');
        } catch (InvoiceDataUnbuildable $unbuildable) {
            $this->assertContains($problem, $unbuildable->problems);
        }
    }

    public function test_a_corrective_draft_without_an_original_is_refused_by_the_profile(): void
    {
        $draft = $this->stornoDraft(['originalInvoiceId' => null]);

        try {
            $this->builder()->buildCorrection($draft, 'FT-2026/00002', 'FT-2026/00001', $this->stornoCorrection());
            $this->fail('A corrective document needs its original.');
        } catch (InvoiceDataUnbuildable $unbuildable) {
            $this->assertContains('original_invoice_id: required', $unbuildable->problems);
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function stornoDraft(array $overrides = []): DocumentDraft
    {
        return $this->draft(array_replace([
            'type' => InvoiceType::Storno,
            'originalInvoiceId' => 5,
            'lines' => [
                new InvoiceLineData(1, 'Consulting', '1', 1000, 2700, -1000, -270, -1270, 'db', 'standard', VatTreatment::Standard),
                new InvoiceLineData(2, 'Books', '1', 2000, 500, -2000, -100, -2100, 'db', 'reduced_2', VatTreatment::Reduced),
            ],
            'netTotal' => -3000,
            'vatTotal' => -370,
            'grossTotal' => -3370,
            'vatSummary' => [new VatSummaryLine(2700, 'standard', -1000, -270, -1270), new VatSummaryLine(500, 'reduced_2', -2000, -100, -2100)],
        ], $overrides));
    }

    protected function modificationDraft(): DocumentDraft
    {
        return $this->draft(['type' => InvoiceType::Modification, 'originalInvoiceId' => 5]);
    }

    private function stornoCorrection(): DocumentCorrection
    {
        return new DocumentCorrection(1, [
            new CorrectionLine(3, 1, CorrectionLineOperation::Modify, new InvoiceLineData(3, 'Consulting', '-1', 1000, 2700, -1000, -270, -1270, 'db', 'standard', VatTreatment::Standard)),
            new CorrectionLine(4, 2, CorrectionLineOperation::Modify, new InvoiceLineData(4, 'Books', '-1', 2000, 500, -2000, -100, -2100, 'db', 'reduced_2', VatTreatment::Reduced)),
        ]);
    }

    /**
     * @return list<string>
     */
    private function texts(DOMXPath $xpath, string $expression): array
    {
        $texts = [];
        $count = $this->xpathInt($xpath, 'count('.$expression.')');

        for ($position = 1; $position <= $count; $position++) {
            $texts[] = (string) $xpath->evaluate('string(('.$expression.')['.$position.'])');
        }

        return $texts;
    }

    private function builder(): InvoiceDataBuilder
    {
        return new InvoiceDataBuilder(new HungarianInvoiceProfile(new ArrayFeatureFlags));
    }
}
