<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Unit;

use FountainTrade\Catalog\Contracts\ProductUnit;
use FountainTrade\Catalog\Services\BarcodeNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BarcodeNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function canonicalForms(): iterable
    {
        yield 'plain digits' => ['5998000000011', '5998000000011'];
        yield 'leading zeros are kept' => ['0012345678905', '0012345678905'];
        yield 'spaces and dashes are dropped' => [' 5998 0000-00011 ', '5998000000011'];
        yield 'float cell artefact' => ['5998000000011.0', '5998000000011'];
        yield 'float cell artefact with comma' => ['5998000000011,00', '5998000000011'];
        yield 'scientific notation is rejected' => ['5.998E+12', null];
        yield 'letters are rejected' => ['59980ABC', null];
        yield 'too short' => ['123', null];
        yield 'too long' => [str_repeat('1', 33), null];
        yield 'null' => [null, null];
    }

    #[DataProvider('canonicalForms')]
    public function test_the_canonical_form_keeps_only_digits_and_leading_zeros(?string $raw, ?string $expected): void
    {
        $this->assertSame($expected, BarcodeNormalizer::canonical($raw));
    }

    /**
     * @return iterable<string, array{string, bool|null}>
     */
    public static function checksums(): iterable
    {
        yield 'valid EAN-13' => ['4006381333931', true];
        yield 'invalid EAN-13' => ['4006381333932', false];
        yield 'valid EAN-8' => ['96385074', true];
        yield 'invalid EAN-8' => ['96385075', false];
        yield 'valid UPC-A' => ['036000291452', true];
        yield 'invalid UPC-A' => ['036000291453', false];
        yield 'internal code is not checked' => ['123456', null];
    }

    #[DataProvider('checksums')]
    public function test_the_gs1_check_digit_is_verified_only_for_gtin_lengths(string $barcode, ?bool $expected): void
    {
        $this->assertSame($expected, BarcodeNormalizer::checksumValid($barcode));
    }

    public function test_upc_a_and_its_zero_padded_ean_13_share_one_key(): void
    {
        $this->assertSame(BarcodeNormalizer::key('036000291452'), BarcodeNormalizer::key('0036000291452'));
        $this->assertSame('123456', BarcodeNormalizer::key('123456'));
    }

    public function test_secondary_barcodes_are_split_on_common_separators(): void
    {
        $this->assertSame(['111111', '222222', '333333'], BarcodeNormalizer::split('111111; 222222,333333|'));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function units(): iterable
    {
        yield 'hungarian piece' => ['db', 'pcs'];
        yield 'english piece' => ['Pcs.', 'pcs'];
        yield 'pair with accent' => ['Pár', 'pair'];
        yield 'package' => ['csomag', 'pack'];
        yield 'square meter' => ['m²', 'm2'];
        yield 'custom unit is kept lowercase' => ['Karton', 'karton'];
        yield 'blank' => ['  ', null];
    }

    #[DataProvider('units')]
    public function test_units_resolve_aliases_and_keep_custom_values(string $text, ?string $expected): void
    {
        $this->assertSame($expected, ProductUnit::normalize($text));
    }
}
