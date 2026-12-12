<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Unit;

use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Support\Quantity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    public function test_quantities_round_trip_through_thousandths_with_either_decimal_mark(): void
    {
        $this->assertSame(1500, Quantity::toMillis('1,5'));
        $this->assertSame(250, Quantity::toMillis('0.25'));
        $this->assertSame('12.007', Quantity::fromMillis(Quantity::toMillis('12.007')));
        $this->assertSame('0.000', Quantity::fromMillis(0));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalid(): iterable
    {
        yield 'negative' => ['-1'];
        yield 'four decimals' => ['1.2345'];
        yield 'text' => ['abc'];
        yield 'empty' => [''];
        yield 'exponent' => ['1e3'];
    }

    #[DataProvider('invalid')]
    public function test_malformed_quantities_are_rejected(string $value): void
    {
        $this->expectException(InvalidProduction::class);

        Quantity::toMillis($value);
    }

    public function test_the_ratio_and_the_loss_percent_are_exact(): void
    {
        $this->assertSame(11_000, Quantity::ratioToTenThousandths('1,1'));
        $this->assertSame('1.1000', Quantity::ratioFromTenThousandths(11_000));
        $this->assertSame(1000, Quantity::percentToBasisPoints('10'));
        $this->assertSame(250, Quantity::percentToBasisPoints('2,5'));
        $this->assertSame(9999, Quantity::percentToBasisPoints('99.99'));
    }
}
