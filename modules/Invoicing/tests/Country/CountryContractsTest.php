<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Country;

use FountainTrade\Invoicing\Contracts\Country\DocumentBuyer;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\NumberingRules;
use FountainTrade\Invoicing\Contracts\Country\PdfTemplate;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Tests\Concerns\BuildsCountryDocuments;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class CountryContractsTest extends TestCase
{
    use BuildsCountryDocuments;

    public function test_every_country_data_object_is_final_and_readonly(): void
    {
        $directory = dirname(__DIR__, 2).'/src/Contracts/Country';
        $checked = 0;

        foreach (glob($directory.'/*.php') ?: [] as $file) {
            $class = 'FountainTrade\\Invoicing\\Contracts\\Country\\'.basename($file, '.php');

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isEnum() || $reflection->isSubclassOf(\Throwable::class)) {
                continue;
            }

            $this->assertTrue($reflection->isFinal(), $class.' must be final');
            $this->assertTrue($reflection->isReadOnly(), $class.' must be readonly');
            $checked++;
        }

        $this->assertGreaterThan(10, $checked);
    }

    public function test_the_buyer_email_is_not_part_of_the_document_snapshot(): void
    {
        foreach ([DocumentDraft::class, DocumentBuyer::class, IssuedDocumentData::class] as $class) {
            foreach ((new ReflectionClass($class))->getProperties() as $property) {
                $this->assertStringNotContainsStringIgnoringCase('email', $property->getName());
            }
        }

        $encoded = json_encode($this->documentDraft(), JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('anna@example.test', $encoded);
    }

    public function test_a_document_draft_summarises_the_vat_per_rate_and_code(): void
    {
        $draft = $this->documentDraft();

        $this->assertSame(InvoiceType::Normal, $draft->type);
        $this->assertSame('Kiss Anna', $draft->buyer->name);
        $this->assertCount(3, $draft->lines);
        $this->assertEquals([
            new VatSummaryLine(2700, 'standard', 2000, 540, 2540),
            new VatSummaryLine(500, 'reduced_2', 1000, 0, 1000),
        ], $draft->vatSummary);
    }

    public function test_a_document_draft_requires_the_seller_snapshot(): void
    {
        $this->expectException(InvalidInvoice::class);

        DocumentDraft::fromInvoice($this->invoiceData(['seller' => null]));
    }

    public function test_numbering_rules_reject_an_invalid_pattern_or_length(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NumberingRules(true, '/[/', 50, true);
    }

    public function test_a_pdf_template_needs_a_valid_identifier_and_version(): void
    {
        $this->assertSame('hu.invoice', (new PdfTemplate('hu.invoice', '1.0.0', ['title' => 'k']))->identifier);

        $this->expectException(InvalidArgumentException::class);

        new PdfTemplate('Bad Id', '1.0.0', []);
    }
}
