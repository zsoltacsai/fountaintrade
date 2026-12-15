<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Money;

use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Money\CurrencyMismatch;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Money\UnknownCurrency;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;

final class MoneyTest extends TestCase
{
    public function test_zero_and_two_decimal_iso_currencies(): void
    {
        $huf = Currency::of('HUF');
        $eur = Currency::of('EUR');
        $jpy = Currency::of('JPY');

        $this->assertSame('HUF', $huf->code);
        $this->assertSame(348, $huf->numericCode);
        $this->assertSame(0, $huf->fractionDigits);
        $this->assertTrue($huf->isZeroDecimal());

        $this->assertSame('EUR', $eur->code);
        $this->assertSame(978, $eur->numericCode);
        $this->assertSame(2, $eur->fractionDigits);
        $this->assertFalse($eur->isZeroDecimal());

        $this->assertSame(0, $jpy->fractionDigits);

        foreach (['USD', 'GBP', 'CZK', 'PLN', 'RON', 'SEK', 'DKK'] as $code) {
            $currency = Currency::of($code);
            $this->assertSame($code, $currency->code);
            $this->assertSame(2, $currency->fractionDigits);
        }
    }

    public function test_currency_code_is_normalized_and_unknown_codes_fail(): void
    {
        $this->assertSame('EUR', Currency::of('eur')->code);

        $this->expectException(UnknownCurrency::class);
        Currency::of('XYZ');
    }

    public function test_integer_minor_and_major_representation_for_huf_and_eur(): void
    {
        $huf = Money::ofMinor(1990, 'HUF');
        $this->assertSame(1990, $huf->minorAmount());
        $this->assertSame('1990', $huf->majorAmount());
        $this->assertSame('HUF 1990', (string) $huf);
        $this->assertSame(['amount' => 1990, 'currency' => 'HUF', 'fractionDigits' => 0], $huf->jsonSerialize());
        $this->assertSame(['amount' => 1390, 'currency' => 'EUR', 'fractionDigits' => 2], Money::ofMinor(1390, 'EUR')->jsonSerialize());

        $hufFromMajor = Money::ofMajor('1990', 'HUF');
        $this->assertTrue($huf->equals($hufFromMajor));

        $eur = Money::ofMinor(1390, 'EUR');
        $this->assertSame(1390, $eur->minorAmount());
        $this->assertSame('13.90', $eur->majorAmount());
        $this->assertSame('EUR 13.90', (string) $eur);

        $eurFromMajor = Money::ofMajor('13.90', 'EUR');
        $this->assertTrue($eur->equals($eurFromMajor));

        $this->assertNotSame('', $huf->format('hu'));
        $this->assertNotSame('', $eur->format('en'));
    }

    public function test_floating_point_inputs_are_rejected_at_type_level(): void
    {
        $this->expectException(TypeError::class);
        /** @phpstan-ignore argument.type */
        Money::ofMajor(13.90, 'EUR');
    }

    public function test_adding_or_subtracting_beyond_the_integer_range_fails_with_a_domain_error(): void
    {
        $max = Money::ofMinor(PHP_INT_MAX, 'HUF');

        try {
            $max->plus(Money::ofMinor(1, 'HUF'));
            $this->fail('The overflowing sum was accepted.');
        } catch (InvalidArgumentException $error) {
            $this->assertStringContainsString('supported range', $error->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        Money::ofMinor(-PHP_INT_MAX, 'HUF')->minus(Money::ofMinor(2, 'HUF'));
    }

    public function test_integer_arithmetic_operations_preserve_precision(): void
    {
        $a = Money::ofMinor(1000, 'EUR');
        $b = Money::ofMinor(390, 'EUR');

        $this->assertSame(1390, $a->plus($b)->minorAmount());
        $this->assertSame(610, $a->minus($b)->minorAmount());
        $this->assertSame(2700, Money::ofMinor(1000, 'EUR')->multipliedBy('2.7')->minorAmount());
        $this->assertSame(333, Money::ofMinor(1000, 'EUR')->dividedBy(3, RoundingRule::HalfUp)->minorAmount());
        $this->assertSame(270, Money::ofMinor(1000, 'HUF')->percentage(2700)->minorAmount());
        $this->assertSame(1390, Money::sum($a, $b)->minorAmount());
        $this->assertSame(390, Money::min($a, $b)->minorAmount());
        $this->assertSame(1000, Money::max($a, $b)->minorAmount());
        $this->assertTrue(Money::zero('HUF')->isZero());
        $this->assertTrue($a->greaterThan($b));
        $this->assertTrue($b->lessThan($a));
        $this->assertSame(1000, $a->negated()->abs()->minorAmount());
    }

    public function test_mixing_currencies_throws_currency_mismatch(): void
    {
        $huf = Money::ofMinor(1000, 'HUF');
        $eur = Money::ofMinor(1000, 'EUR');

        $this->expectException(CurrencyMismatch::class);
        $huf->plus($eur);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function cash5Cases(): iterable
    {
        yield '0' => [0, 0];
        yield '1' => [1, 0];
        yield '2' => [2, 0];
        yield '3' => [3, 5];
        yield '4' => [4, 5];
        yield '5' => [5, 5];
        yield '6' => [6, 5];
        yield '7' => [7, 5];
        yield '8' => [8, 10];
        yield '9' => [9, 10];
        yield '1992' => [1992, 1990];
        yield '1993' => [1993, 1995];
        yield 'negative -2' => [-2, 0];
        yield 'negative -3' => [-3, -5];
        yield 'negative -7' => [-7, -5];
        yield 'negative -8' => [-8, -10];
    }

    #[DataProvider('cash5Cases')]
    public function test_cash_5_rounding_rule(int $input, int $expected): void
    {
        $rounded = Money::ofMinor($input, 'HUF')->round(RoundingRule::Cash5);

        $this->assertSame($expected, $rounded->minorAmount());
    }

    /**
     * @return iterable<string, array{int, string, int}>
     */
    public static function ending90Cases(): iterable
    {
        yield 'eur 13.10 -> 12.90' => [1310, 'EUR', 1290];
        yield 'eur 13.40 -> 13.90 (midpoint half-up)' => [1340, 'EUR', 1390];
        yield 'eur 13.45 -> 13.90' => [1345, 'EUR', 1390];
        yield 'eur 13.90 -> 13.90' => [1390, 'EUR', 1390];
        yield 'eur 0.50 -> 0.90' => [50, 'EUR', 90];
        yield 'eur 0.20 -> 0.90 minimum positive' => [20, 'EUR', 90];
        yield 'eur 0.00 -> 0.00' => [0, 'EUR', 0];
        yield 'eur -13.45 -> -13.90' => [-1345, 'EUR', -1390];
        yield 'huf 4950 -> 4990' => [4950, 'HUF', 4990];
        yield 'huf 4910 -> 4890' => [4910, 'HUF', 4890];
    }

    #[DataProvider('ending90Cases')]
    public function test_ending_90_rounding_rule(int $input, string $currency, int $expected): void
    {
        $rounded = Money::ofMinor($input, $currency)->round(RoundingRule::Ending90);

        $this->assertSame($expected, $rounded->minorAmount());
    }

    public function test_half_up_and_half_even_rounding_rules(): void
    {
        $this->assertSame(3, Money::ofMinor(5, 'HUF')->dividedBy(2, RoundingRule::HalfUp)->minorAmount());
        $this->assertSame(2, Money::ofMinor(5, 'HUF')->dividedBy(2, RoundingRule::HalfEven)->minorAmount());
        $this->assertSame(4, Money::ofMinor(7, 'HUF')->dividedBy(2, RoundingRule::HalfEven)->minorAmount());
        $this->assertSame(2, Money::ofMinor(5, 'HUF')->dividedBy(2, RoundingRule::Down)->minorAmount());
        $this->assertSame(3, Money::ofMinor(5, 'HUF')->dividedBy(2, RoundingRule::Up)->minorAmount());
    }

    public function test_allocate_and_split_preserve_total_minor_units(): void
    {
        $total = Money::ofMinor(100, 'EUR');
        $allocated = $total->allocate([1, 1, 1]);

        $this->assertCount(3, $allocated);
        $this->assertSame(100, Money::sum(...$allocated)->minorAmount());
        $this->assertSame([34, 33, 33], array_map(static fn (Money $m): int => $m->minorAmount(), $allocated));

        $split = $total->split(3);
        $this->assertCount(3, $split);
        $this->assertSame(100, Money::sum(...$split)->minorAmount());
    }

    public function test_unnecessary_rounding_rejects_precision_loss(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::ofMajor('13.905', 'EUR');
    }
}
