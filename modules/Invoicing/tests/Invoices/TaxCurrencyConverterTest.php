<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use FountainTrade\Invoicing\Contracts\Country\TaxCurrencyConverter;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TaxCurrencyConverterTest extends TestCase
{
    /**
     * @return array<string, array{int, string, int}>
     */
    public static function goldenConversions(): array
    {
        return [
            'whole euros' => [10000, '366.200000', 36620],
            'rounds down below half' => [2700, '366.200000', 9887],
            'rounds up above half' => [555, '366.200000', 2032],
            'ties go away from zero' => [50, '391.000000', 196],
            'negative ties are symmetric' => [-50, '391.000000', -196],
            'negative amounts mirror positive ones' => [-2700, '366.200000', -9887],
            'zero stays zero' => [0, '366.200000', 0],
            'six decimal rate' => [100, '342.183456', 342],
        ];
    }

    #[DataProvider('goldenConversions')]
    public function test_a_foreign_minor_amount_converts_to_whole_forints_half_up(int $minor, string $rate, int $expected): void
    {
        $this->assertSame($expected, (new TaxCurrencyConverter('EUR', 'HUF', $rate))->convert($minor));
    }

    public function test_the_vat_is_converted_per_rate_and_summed_not_converted_from_the_total(): void
    {
        $converter = new TaxCurrencyConverter('EUR', 'HUF', '366.200000');
        $summary = VatSummaryLine::group([
            $this->line(1, 10000, 2700, 12700, 2700),
            $this->line(2, 5000, 250, 5250, 500),
            $this->line(3, 1, 0, 1, 2700),
        ]);

        $this->assertCount(2, $summary);
        $this->assertSame([9887, 916], $converter->vatPerRate($summary));
        $this->assertSame(10803, $converter->vatTotal($summary));
    }

    public function test_the_unit_price_keeps_two_decimals_in_the_tax_currency(): void
    {
        $this->assertSame('1831.00', (string) (new TaxCurrencyConverter('EUR', 'HUF', '366.200000'))->convertToScale(500, 2));
        $this->assertSame('3.66', (string) (new TaxCurrencyConverter('EUR', 'HUF', '366.200000'))->convertToScale(1, 2));
    }

    private function line(int $id, int $net, int $vat, int $gross, int $basisPoints): InvoiceLineData
    {
        return new InvoiceLineData($id, 'Item '.$id, '1', $net, $basisPoints, $net, $vat, $gross, 'db', 'standard');
    }
}
