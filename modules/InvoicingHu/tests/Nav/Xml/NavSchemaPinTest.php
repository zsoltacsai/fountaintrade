<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav\Xml;

use FountainTrade\InvoicingHu\Tests\Concerns\ValidatesNavXml;
use PHPUnit\Framework\TestCase;

final class NavSchemaPinTest extends TestCase
{
    use ValidatesNavXml;

    private const array PINNED = [
        'invoiceData.xsd' => 'e9053b21904c406adb8fce87cb83361f888247e6cd6409eac4aa651de7a86c1d',
        'invoiceBase.xsd' => '49362a6ede64afcfeba1c5c3726f6216e3a8cd1dbad0c071b85811759ad4acc9',
        'invoiceApi.xsd' => '268c923298fea89832699c509d57fbe3b28d1b2956322294cffc9840dd78e656',
        'common.xsd' => '0ad7a99292d9b5c967d0cf1f37ceafd9945ac456b534963c7c72a6e7bb42971c',
    ];

    public function test_the_official_schemas_are_pinned_by_content(): void
    {
        foreach (self::PINNED as $file => $hash) {
            $this->assertSame($hash, hash_file('sha256', __DIR__.'/schema/'.$file), $file);
        }
    }

    public function test_the_sources_document_lists_every_pinned_schema_with_its_hash(): void
    {
        $sources = (string) file_get_contents(__DIR__.'/schema/SOURCES.md');

        foreach (self::PINNED as $file => $hash) {
            $this->assertStringContainsString('`'.$file.'`', $sources);
            $this->assertStringContainsString($hash, $sources);
        }
    }

    public function test_the_nav_licence_text_accompanies_the_pinned_schemas(): void
    {
        $licence = (string) file_get_contents(__DIR__.'/schema/LICENCE-NAV.md');

        $this->assertStringContainsString('MIT License', $licence);
        $this->assertStringContainsString('Copyright (c) 2019 Nemzeti Adó - és Vámhivatal', $licence);
        $this->assertStringContainsString('The above copyright notice and this permission notice shall be included in all copies', $licence);
    }

    public function test_the_validator_rejects_an_invoice_data_document_without_content(): void
    {
        $errors = $this->schemaErrors('<InvoiceData xmlns="http://schemas.nav.gov.hu/OSA/3.0/data"/>');

        $this->assertNotSame([], $errors);
    }
}
