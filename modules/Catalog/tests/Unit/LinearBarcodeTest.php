<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Unit;

use FountainTrade\Catalog\Services\LinearBarcode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LinearBarcodeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function payloads(): iterable
    {
        yield 'ean13 gs1 example' => ['400638133393', 1];
        yield 'ean13 wikipedia' => ['590123412345', 7];
        yield 'ean8' => ['9638507', 4];
        yield 'upc-a' => ['03600029145', 2];
    }

    #[DataProvider('payloads')]
    public function test_the_check_digit_matches_known_codes(string $payload, int $expected): void
    {
        $this->assertSame($expected, LinearBarcode::checkDigit($payload));
    }

    public function test_an_ean13_has_ninety_five_modules_with_guard_patterns(): void
    {
        $modules = LinearBarcode::modules('4006381333931');

        $this->assertNotNull($modules);
        $this->assertSame(95, strlen($modules));
        $this->assertSame('101', substr($modules, 0, 3));
        $this->assertSame('01010', substr($modules, 45, 5));
        $this->assertSame('101', substr($modules, 92, 3));
        $this->assertSame('1100110', substr($modules, 85, 7));
    }

    public function test_upc_a_matches_the_ean13_with_a_leading_zero(): void
    {
        $this->assertSame(LinearBarcode::modules('0036000291452'), LinearBarcode::modules('036000291452'));
    }

    public function test_an_ean8_has_sixty_seven_modules(): void
    {
        $modules = LinearBarcode::modules('96385074');

        $this->assertNotNull($modules);
        $this->assertSame(67, strlen($modules));
        $this->assertSame('01010', substr($modules, 31, 5));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsupported(): iterable
    {
        yield 'bad checksum' => ['4006381333932'];
        yield 'wrong length' => ['12345'];
        yield 'letters' => ['40063813339A1'];
        yield 'gtin14' => ['04006381333931'];
    }

    #[DataProvider('unsupported')]
    public function test_unsupported_codes_have_no_symbol(string $code): void
    {
        $this->assertNull(LinearBarcode::modules($code));
        $this->assertNull(LinearBarcode::svg($code));
    }

    public function test_the_svg_contains_bars_and_the_human_readable_code(): void
    {
        $svg = LinearBarcode::svg('4006381333931');

        $this->assertNotNull($svg);
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('<rect', $svg);
        $this->assertStringContainsString('>4006381333931</text>', $svg);
    }
}
