<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use FountainTrade\Pos\Sales\SaleRequestFingerprint;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SaleRequestFingerprintTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function equalDecimals(): iterable
    {
        yield 'trailing zeros' => ['1.0', '1.00'];
        yield 'integer and scaled' => ['2', '2.000'];
        yield 'comma separator' => ['10,5', '10.50'];
        yield 'leading zero fraction' => ['0.5', '0.500'];
        yield 'whole hundreds' => ['100', '100.00'];
        yield 'surrounding spaces' => [' 7 ', '7.0'];
        yield 'zero' => ['0', '0.00'];
        yield 'negative zero' => ['-0', '0.0'];
    }

    #[DataProvider('equalDecimals')]
    public function test_equal_decimal_values_share_one_canonical_form(string $a, string $b): void
    {
        $this->assertSame(SaleRequestFingerprint::decimal($a), SaleRequestFingerprint::decimal($b));
    }

    public function test_different_values_stay_different(): void
    {
        $this->assertNotSame(SaleRequestFingerprint::decimal('1.5'), SaleRequestFingerprint::decimal('1.05'));
        $this->assertNotSame(SaleRequestFingerprint::decimal('100'), SaleRequestFingerprint::decimal('10'));
        $this->assertSame('100', SaleRequestFingerprint::decimal('100.00'));
        $this->assertSame('', SaleRequestFingerprint::decimal(''));
    }

    public function test_the_fingerprint_ignores_number_formatting_but_not_content(): void
    {
        $sale = static fn (string $quantity, string $price, ?string $cash, string $note = ''): array => [
            'location_id' => 3,
            'customer_id' => null,
            'payment_method' => 'cash',
            'cash_received' => $cash,
            'note' => $note,
            'lines' => [[
                'product_sku' => 'COLA-05',
                'description' => null,
                'quantity' => $quantity,
                'unit_price' => $price,
                'vat_rate_code' => 'standard',
                'price_basis' => 'gross',
            ]],
        ];

        $base = SaleRequestFingerprint::of(7, $sale('2', '499', '2000'));

        $this->assertSame($base, SaleRequestFingerprint::of(7, $sale('2.000', '499.00', '2000.00')));
        $this->assertSame($base, SaleRequestFingerprint::of('7', $sale('2,0', '499,0', '2000,0')));
        $this->assertNotSame($base, SaleRequestFingerprint::of(7, $sale('3', '499', '2000')));
        $this->assertNotSame($base, SaleRequestFingerprint::of(7, $sale('2', '498', '2000')));
        $this->assertNotSame($base, SaleRequestFingerprint::of(7, $sale('2', '499', '3000')));
        $this->assertNotSame($base, SaleRequestFingerprint::of(7, $sale('2', '499', '2000', 'changed')));
        $this->assertNotSame($base, SaleRequestFingerprint::of(8, $sale('2', '499', '2000')));
    }
}
