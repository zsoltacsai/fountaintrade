<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Import;

use FountainTrade\Inventory\Import\QuantityParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuantityParserTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function accepted(): iterable
    {
        yield 'integer' => ['12', 12_000];
        yield 'zero' => ['0', 0];
        yield 'negative zero' => ['-0', 0];
        yield 'plus sign' => ['+7', 7_000];
        yield 'dot decimal' => ['1.5', 1_500];
        yield 'comma decimal' => ['1,5', 1_500];
        yield 'leading separator' => [',25', 250];
        yield 'three decimals' => ['0,125', 125];
        yield 'trailing zeros beyond scale' => ['10,5000', 10_500];
        yield 'space grouping' => ['1 234,5', 1_234_500];
        yield 'no-break space grouping' => ["1\u{00A0}234", 1_234_000];
        yield 'dot grouping with comma decimal' => ['1.234,56', 1_234_560];
        yield 'comma grouping with dot decimal' => ['1,234.56', 1_234_560];
        yield 'repeated dot grouping' => ['1.234.567', 1_234_567_000];
        yield 'repeated comma grouping' => ['1,234,567', 1_234_567_000];
        yield 'maximum' => ['999999999.999', 999_999_999_999];
    }

    #[DataProvider('accepted')]
    public function test_it_parses_hungarian_and_english_quantities(string $raw, int $millis): void
    {
        $parsed = QuantityParser::parse($raw);

        $this->assertNull($parsed->error);
        $this->assertSame($millis, $parsed->millis);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rejected(): iterable
    {
        yield 'text' => ['abc', 'invalid_value'];
        yield 'scientific notation' => ['1e3', 'invalid_value'];
        yield 'currency' => ['5 Ft', 'invalid_value'];
        yield 'trailing separator' => ['5,', 'invalid_value'];
        yield 'broken grouping' => ['1.23.456', 'invalid_value'];
        yield 'mixed separators out of order' => ['1,23.456,7', 'invalid_value'];
        yield 'negative' => ['-1', 'quantity_negative'];
        yield 'negative decimal' => ['-0,5', 'quantity_negative'];
        yield 'too many decimals' => ['1,2345', 'quantity_precision'];
        yield 'too large' => ['1000000000', 'quantity_too_large'];
    }

    #[DataProvider('rejected')]
    public function test_it_rejects_ambiguous_or_unsafe_quantities_without_rounding(string $raw, string $error): void
    {
        $parsed = QuantityParser::parse($raw);

        $this->assertSame($error, $parsed->error);
        $this->assertNull($parsed->millis);
    }

    public function test_a_single_separator_before_three_digits_is_a_decimal_point_and_flagged(): void
    {
        $parsed = QuantityParser::parse('1,500');

        $this->assertSame(1_500, $parsed->millis);
        $this->assertTrue($parsed->separatorAmbiguous);
        $this->assertFalse(QuantityParser::parse('1,50')->separatorAmbiguous);
        $this->assertFalse(QuantityParser::parse('1.234,500')->separatorAmbiguous);
        $this->assertFalse(QuantityParser::parse('1.234.567')->separatorAmbiguous);
        $this->assertFalse(QuantityParser::parse('0,125')->separatorAmbiguous);
        $this->assertFalse(QuantityParser::parse('0.500')->separatorAmbiguous);
        $this->assertFalse(QuantityParser::parse('0,5')->separatorAmbiguous);
        $this->assertTrue(QuantityParser::parse('2.500')->separatorAmbiguous);
    }
}
