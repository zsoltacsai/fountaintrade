<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav\Xml;

use DOMDocument;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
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

final class InvoiceDataBuilderTest extends TestCase
{
    use BuildsHungarianDrafts;
    use ValidatesNavXml;

    /**
     * @return array<string, array{string, callable(self): DocumentDraft, string}>
     */
    public static function goldenCases(): array
    {
        return [
            'two vat rates' => ['two-vat-rates', static fn (self $t): DocumentDraft => $t->draft(), 'FT-2026/00001'],
            'private person buyer' => ['private-person', static fn (self $t): DocumentDraft => $t->draft(['buyer' => $t->privateBuyer()]), 'FT-2026/00002'],
            'subject exempt seller' => ['subject-exempt', static fn (self $t): DocumentDraft => $t->exemptDraft(), 'FT-2026/00003'],
        ];
    }

    /**
     * @param  callable(self): DocumentDraft  $draft
     */
    #[DataProvider('goldenCases')]
    public function test_the_golden_documents_are_valid_against_the_pinned_schema_and_stay_stable(string $name, callable $draft, string $number): void
    {
        $xml = $this->builder()->build($draft($this), $number);

        $this->assertValidInvoiceData($xml);
        $this->assertSame((string) file_get_contents(__DIR__.'/golden/'.$name.'.xml'), $this->normalisedXml($xml));
    }

    public function test_a_private_person_buyer_has_neither_name_nor_address_in_the_xml(): void
    {
        $xml = $this->builder()->build($this->draft(['buyer' => $this->privateBuyer(['name' => 'Kiss Anna', 'addressLine' => 'Titkos utca 9.'])]), 'FT-2026/00002');
        $xpath = $this->xpath($xml);

        $this->assertValidInvoiceData($xml);
        $this->assertSame('PRIVATE_PERSON', $xpath->evaluate('string(//d:customerInfo/d:customerVatStatus)'));
        $this->assertSame(1, $this->xpathInt($xpath, 'count(//d:customerInfo/*)'));
        $this->assertStringNotContainsString('Kiss', $xml);
        $this->assertStringNotContainsString('Titkos', $xml);
    }

    public function test_the_per_rate_vat_summary_equals_the_sum_of_the_lines_for_the_three_five_forint_case(): void
    {
        $lines = [
            new InvoiceLineData(1, 'Alpha', '1', 5, 2700, 5, 1, 6, 'db', 'standard', VatTreatment::Standard),
            new InvoiceLineData(2, 'Beta', '1', 5, 2700, 5, 1, 6, 'db', 'standard', VatTreatment::Standard),
            new InvoiceLineData(3, 'Gamma', '1', 5, 2700, 5, 2, 7, 'db', 'standard', VatTreatment::Standard),
        ];
        $xml = $this->builder()->build($this->draft([
            'lines' => $lines,
            'netTotal' => 15,
            'vatTotal' => 4,
            'grossTotal' => 19,
            'vatSummary' => [new VatSummaryLine(2700, 'standard', 15, 4, 19)],
        ]), 'FT-2026/00004');
        $xpath = $this->xpath($xml);

        $this->assertValidInvoiceData($xml);
        $this->assertSame('4.00', $xpath->evaluate('string(//d:summaryByVatRate/d:vatRateVatData/d:vatRateVatAmount)'));
        $this->assertSame('4.00', $xpath->evaluate('string(//d:summaryByVatRate/d:vatRateVatData/d:vatRateVatAmountHUF)'));
        $this->assertSame('4.00', $xpath->evaluate('string(//d:summaryNormal/d:invoiceVatAmount)'));
        $this->assertEqualsWithDelta(4.0, $xpath->evaluate('sum(//d:line//d:lineVatAmount)'), 0.001);
        $this->assertEqualsWithDelta(19.0, $xpath->evaluate('sum(//d:line//d:lineGrossAmountNormal)'), 0.001);
    }

    public function test_every_vat_rate_of_the_profile_is_written_with_its_own_element(): void
    {
        $xml = $this->builder()->build($this->draft(), 'FT-2026/00001');
        $xpath = $this->xpath($xml);

        $this->assertSame('0.2700', $xpath->evaluate('string(//d:line[d:lineNumber=1]//d:lineVatRate/d:vatPercentage)'));
        $this->assertSame('0.0500', $xpath->evaluate('string(//d:line[d:lineNumber=2]//d:lineVatRate/d:vatPercentage)'));
        $this->assertSame(2, $this->xpathInt($xpath, 'count(//d:summaryByVatRate)'));
    }

    public function test_the_exempt_seller_uses_the_subject_exemption_branch(): void
    {
        $xml = $this->builder()->build($this->exemptDraft(), 'FT-2026/00003');
        $xpath = $this->xpath($xml);

        $this->assertSame('AAM', $xpath->evaluate('string(//d:summaryByVatRate/d:vatRate/d:vatExemption/d:case)'));
        $this->assertSame(0, $this->xpathInt($xpath, 'count(//d:vatPercentage)'));
    }

    /**
     * @return array<string, array{callable(self): DocumentDraft, string}>
     */
    public static function outOfScope(): array
    {
        return [
            'foreign currency' => [static fn (self $t): DocumentDraft => $t->draft(['currencyCode' => 'EUR']), 'currency_code: foreign_currency_not_supported'],
            'foreign buyer' => [static fn (self $t): DocumentDraft => $t->draft(['buyer' => $t->buyer(['countryCode' => 'DE'])]), 'buyer.country_code: foreign_buyer_not_supported'],
            'storno document' => [static fn (self $t): DocumentDraft => $t->draft(['type' => InvoiceType::Storno, 'originalInvoiceId' => 5]), 'type: invoice_type_not_supported'],
            'modification document' => [static fn (self $t): DocumentDraft => $t->draft(['type' => InvoiceType::Modification, 'originalInvoiceId' => 5]), 'type: invoice_type_not_supported'],
            'unresolved appearance' => [static fn (self $t): DocumentDraft => $t->draft(['appearance' => null]), 'appearance: required'],
            'unknown payment method' => [static fn (self $t): DocumentDraft => $t->draft(['paymentMethod' => 'barter']), 'payment_method: payment_method_not_supported'],
            'vat summary that does not match the lines' => [static fn (self $t): DocumentDraft => $t->draft(['vatSummary' => [new VatSummaryLine(2700, 'standard', 1000, 271, 1271), new VatSummaryLine(500, 'reduced_2', 2000, 100, 2100)]]), 'vat_summary: does_not_match_lines'],
            'totals that do not match the lines' => [static fn (self $t): DocumentDraft => $t->draft(['grossTotal' => 3371]), 'totals: do_not_match_lines'],
            'line that does not add up' => [static fn (self $t): DocumentDraft => $t->draft(['lines' => [new InvoiceLineData(1, 'Broken', '1', 1000, 2700, 1000, 270, 1271, 'db', 'standard', VatTreatment::Standard)], 'netTotal' => 1000, 'vatTotal' => 270, 'grossTotal' => 1271, 'vatSummary' => [new VatSummaryLine(2700, 'standard', 1000, 270, 1271)]]), 'lines.1: amounts_do_not_add_up'],
            'forged unit price' => [static fn (self $t): DocumentDraft => $t->draft(['lines' => [new InvoiceLineData(1, 'Forged', '1', 999, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard)], 'netTotal' => 1000, 'vatTotal' => 270, 'grossTotal' => 1270, 'vatSummary' => [new VatSummaryLine(2700, 'standard', 1000, 270, 1270)]]), 'lines.1: net_does_not_match_quantity_and_unit_price'],
            'forged quantity' => [static fn (self $t): DocumentDraft => $t->draft(['lines' => [new InvoiceLineData(1, 'Forged', '2', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard)], 'netTotal' => 1000, 'vatTotal' => 270, 'grossTotal' => 1270, 'vatSummary' => [new VatSummaryLine(2700, 'standard', 1000, 270, 1270)]]), 'lines.1: net_does_not_match_quantity_and_unit_price'],
            'zero quantity' => [static fn (self $t): DocumentDraft => $t->draft(['lines' => [new InvoiceLineData(1, 'Free', '0', 1000, 2700, 0, 0, 0, 'db', 'standard', VatTreatment::Standard)], 'netTotal' => 0, 'vatTotal' => 0, 'grossTotal' => 0, 'vatSummary' => [new VatSummaryLine(2700, 'standard', 0, 0, 0)]]), 'lines.1.quantity: invalid'],
            'malformed quantity' => [static fn (self $t): DocumentDraft => $t->draft(['lines' => [new InvoiceLineData(1, 'Broken', 'abc', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard)], 'netTotal' => 1000, 'vatTotal' => 270, 'grossTotal' => 1270, 'vatSummary' => [new VatSummaryLine(2700, 'standard', 1000, 270, 1270)]]), 'lines.1.quantity: invalid'],
            'description longer than the schema allows' => [static fn (self $t): DocumentDraft => $t->draft(['lines' => [new InvoiceLineData(1, str_repeat('á', 513), '1', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard)], 'netTotal' => 1000, 'vatTotal' => 270, 'grossTotal' => 1270, 'vatSummary' => [new VatSummaryLine(2700, 'standard', 1000, 270, 1270)]]), 'lines.1.description: too_long'],
            'postal code the schema refuses' => [static fn (self $t): DocumentDraft => $t->draft(['buyer' => $t->buyer(['postalCode' => '1'])]), 'buyer.postal_code: invalid'],
        ];
    }

    /**
     * @param  callable(self): DocumentDraft  $draft
     */
    #[DataProvider('outOfScope')]
    public function test_a_document_the_builder_cannot_express_never_produces_xml(callable $draft, string $problem): void
    {
        try {
            $this->builder()->build($draft($this), 'FT-2026/00009');
            $this->fail('The document must not be expressed as NAV invoice data.');
        } catch (InvoiceDataUnbuildable $unbuildable) {
            $this->assertContains($problem, $unbuildable->problems);
        }
    }

    public function test_a_fractional_quantity_must_round_half_up_to_the_whole_forint_line_net(): void
    {
        $lines = [
            new InvoiceLineData(1, 'Half', '1,5', 333, 2700, 500, 135, 635, 'kg', 'standard', VatTreatment::Standard),
            new InvoiceLineData(2, 'Third', '2.5', 1, 2700, 3, 1, 4, 'kg', 'standard', VatTreatment::Standard),
        ];
        $xml = $this->builder()->build($this->draft([
            'lines' => $lines,
            'netTotal' => 503,
            'vatTotal' => 136,
            'grossTotal' => 639,
            'vatSummary' => [new VatSummaryLine(2700, 'standard', 503, 136, 639)],
        ]), 'FT-2026/00010');

        $this->assertValidInvoiceData($xml);
        $this->assertSame('1.5', $this->xpath($xml)->evaluate('string(//d:line[d:lineNumber=1]/d:quantity)'));
    }

    public function test_a_rounding_that_goes_the_other_way_is_refused(): void
    {
        $lines = [new InvoiceLineData(1, 'Down', '1.5', 333, 2700, 499, 135, 634, 'kg', 'standard', VatTreatment::Standard)];

        try {
            $this->builder()->build($this->draft([
                'lines' => $lines,
                'netTotal' => 499,
                'vatTotal' => 135,
                'grossTotal' => 634,
                'vatSummary' => [new VatSummaryLine(2700, 'standard', 499, 135, 634)],
            ]), 'FT-2026/00010');
            $this->fail('The line net must follow the half-up rounding of quantity times unit price.');
        } catch (InvoiceDataUnbuildable $unbuildable) {
            $this->assertContains('lines.1: net_does_not_match_quantity_and_unit_price', $unbuildable->problems);
        }
    }

    public function test_a_document_with_more_lines_than_can_fit_the_nav_size_limit_is_refused_early(): void
    {
        try {
            $this->builder()->build($this->uniformDraft(InvoiceDataBuilder::MAX_LINES + 1, 'x'), 'FT-2026/00011');
            $this->fail('Too many lines must be refused.');
        } catch (InvoiceDataUnbuildable $unbuildable) {
            $this->assertSame(['lines: too_many'], $unbuildable->problems);
        }
    }

    public function test_an_xml_over_the_size_limit_is_refused(): void
    {
        try {
            $this->builder()->build($this->uniformDraft(7000, str_repeat('á', 512)), 'FT-2026/00012');
            $this->fail('An oversized XML must be refused.');
        } catch (InvoiceDataUnbuildable $unbuildable) {
            $this->assertContains('xml: too_large', $unbuildable->problems);
        }
    }

    public function test_the_smallest_possible_line_is_not_smaller_than_the_assumed_minimum(): void
    {
        $lines = [new InvoiceLineData(1, 'x', '1', 0, 2700, 0, 0, 0, 'm', 'standard', VatTreatment::Standard)];
        $xml = $this->builder()->build($this->draft([
            'lines' => $lines,
            'netTotal' => 0,
            'vatTotal' => 0,
            'grossTotal' => 0,
            'vatSummary' => [new VatSummaryLine(2700, 'standard', 0, 0, 0)],
        ]), 'FT-2026/00013');
        $document = new DOMDocument;
        $document->loadXML($xml, LIBXML_NONET);
        $line = $document->getElementsByTagNameNS('http://schemas.nav.gov.hu/OSA/3.0/data', 'line')->item(0);

        $this->assertNotNull($line);
        $this->assertGreaterThanOrEqual(InvoiceDataBuilder::MIN_LINE_BYTES, strlen((string) $document->saveXML($line)));
        $this->assertSame(intdiv(InvoiceDataBuilder::MAX_XML_BYTES, InvoiceDataBuilder::MIN_LINE_BYTES), InvoiceDataBuilder::MAX_LINES);
    }

    public function test_the_refusal_reports_codes_only_and_no_personal_data(): void
    {
        try {
            $this->builder()->build($this->draft(['buyer' => $this->buyer(['name' => 'Titkos Vevő Kft.', 'countryCode' => 'DE'])]), 'FT-2026/00009');
            $this->fail('The document must not be expressed as NAV invoice data.');
        } catch (InvoiceDataUnbuildable $unbuildable) {
            $this->assertStringNotContainsString('Titkos', $unbuildable->getMessage());
            $this->assertStringNotContainsString('Titkos', implode(' ', $unbuildable->problems));
        }
    }

    public function test_user_text_is_encoded_and_control_characters_are_removed(): void
    {
        $description = "Tétel & <i>\"x\"</i> 'y'\t\x07\nsor \u{1F600}\u{FFFE}";
        $lines = [new InvoiceLineData(1, $description, '1', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard)];
        $xml = $this->builder()->build($this->draft([
            'lines' => $lines,
            'netTotal' => 1000,
            'vatTotal' => 270,
            'grossTotal' => 1270,
            'vatSummary' => [new VatSummaryLine(2700, 'standard', 1000, 270, 1270)],
            'buyer' => $this->buyer(['name' => "Vevő &\n<Kft>\x00"]),
        ]), 'FT-2026/00005');
        $xpath = $this->xpath($xml);

        $this->assertValidInvoiceData($xml);
        $this->assertSame("Tétel & <i>\"x\"</i> 'y' sor \u{1F600}", $xpath->evaluate('string(//d:line/d:lineDescription)'));
        $this->assertSame('Vevő & <Kft>', $xpath->evaluate('string(//d:customerInfo/d:customerName)'));
        $this->assertStringContainsString('&amp;', $xml);
        $this->assertStringContainsString('&lt;i&gt;', $xml);
        $this->assertSame(0, preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $xml));
    }

    public function test_invalid_utf8_input_does_not_break_the_document(): void
    {
        $lines = [new InvoiceLineData(1, "Hib\xC3\x28s", '1', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard)];
        $xml = $this->builder()->build($this->draft([
            'lines' => $lines,
            'netTotal' => 1000,
            'vatTotal' => 270,
            'grossTotal' => 1270,
            'vatSummary' => [new VatSummaryLine(2700, 'standard', 1000, 270, 1270)],
        ]), 'FT-2026/00006');

        $this->assertTrue(mb_check_encoding($xml, 'UTF-8'));
        $this->assertValidInvoiceData($xml);
    }

    public function test_units_are_mapped_to_the_schema_enumeration_or_kept_as_own_unit(): void
    {
        $lines = [
            new InvoiceLineData(1, 'Hours', '2', 1000, 2700, 2000, 540, 2540, 'óra', 'standard', VatTreatment::Standard),
            new InvoiceLineData(2, 'Boxes', '1', 1000, 2700, 1000, 270, 1270, 'doboz', 'standard', VatTreatment::Standard),
        ];
        $xml = $this->builder()->build($this->draft([
            'lines' => $lines,
            'netTotal' => 3000,
            'vatTotal' => 810,
            'grossTotal' => 3810,
            'vatSummary' => [new VatSummaryLine(2700, 'standard', 3000, 810, 3810)],
        ]), 'FT-2026/00007');
        $xpath = $this->xpath($xml);

        $this->assertValidInvoiceData($xml);
        $this->assertSame('HOUR', $xpath->evaluate('string(//d:line[d:lineNumber=1]/d:unitOfMeasure)'));
        $this->assertSame('OWN', $xpath->evaluate('string(//d:line[d:lineNumber=2]/d:unitOfMeasure)'));
        $this->assertSame('doboz', $xpath->evaluate('string(//d:line[d:lineNumber=2]/d:unitOfMeasureOwn)'));
    }

    public function test_a_seller_without_a_street_type_gets_a_simple_address(): void
    {
        $xml = $this->builder()->build($this->draft(['seller' => $this->seller(['streetType' => null])]), 'FT-2026/00008');
        $xpath = $this->xpath($xml);

        $this->assertValidInvoiceData($xml);
        $this->assertSame(1, $this->xpathInt($xpath, 'count(//d:supplierAddress/b:simpleAddress)'));
        $this->assertSame('Fő 1', $xpath->evaluate('string(//d:supplierAddress/b:simpleAddress/b:additionalAddressDetail)'));
    }

    public function test_the_xml_carries_no_credentials_or_envelope_elements(): void
    {
        $xml = $this->builder()->build($this->draft(), 'FT-2026/00001');
        $xpath = $this->xpath($xml);

        $this->assertSame(0, $this->xpathInt($xpath, 'count(//*[contains(local-name(), "assword") or contains(local-name(), "ignature") or contains(local-name(), "oken") or contains(local-name(), "ogin") or contains(local-name(), "Key") or local-name()="user" or local-name()="software"])'));
    }

    private function builder(): InvoiceDataBuilder
    {
        return new InvoiceDataBuilder(new HungarianInvoiceProfile(new ArrayFeatureFlags));
    }

    private function uniformDraft(int $count, string $description): DocumentDraft
    {
        $lines = [];

        for ($number = 1; $number <= $count; $number++) {
            $lines[] = new InvoiceLineData($number, $description, '1', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard);
        }

        return $this->draft([
            'lines' => $lines,
            'netTotal' => 1000 * $count,
            'vatTotal' => 270 * $count,
            'grossTotal' => 1270 * $count,
            'vatSummary' => [new VatSummaryLine(2700, 'standard', 1000 * $count, 270 * $count, 1270 * $count)],
        ]);
    }

    private function exemptDraft(): DocumentDraft
    {
        return $this->draft([
            'seller' => $this->seller(['vatStatus' => HungarianInvoiceProfile::EXEMPT_SELLER_STATUS]),
            'lines' => [new InvoiceLineData(1, 'Tanácsadás', '2', 15000, 0, 30000, 0, 30000, 'óra', HungarianInvoiceProfile::EXEMPT_CODE, VatTreatment::SubjectExempt)],
            'netTotal' => 30000,
            'vatTotal' => 0,
            'grossTotal' => 30000,
            'vatSummary' => [new VatSummaryLine(0, HungarianInvoiceProfile::EXEMPT_CODE, 30000, 0, 30000)],
        ]);
    }
}
