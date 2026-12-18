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

    public function test_a_negated_document_gets_the_mirror_image_of_the_original_allocation(): void
    {
        $converter = new TaxCurrencyConverter('EUR', 'HUF', '366.200000');
        $original = [
            $this->line(1, 5, 1, 6, 2700),
            $this->line(2, 5, 1, 6, 2700),
            $this->line(3, 5, 1, 6, 2700),
            $this->line(4, 7, 3, 10, 2700),
        ];
        $negated = array_map(
            fn (InvoiceLineData $line): InvoiceLineData => $this->line($line->id, -$line->netTotal, -$line->vatTotal, -$line->grossTotal, 2700),
            $original,
        );

        $positive = $converter->allocate($original);
        $negative = $converter->allocate($negated);

        $this->assertSame(
            array_map(static fn ($amounts): int => -$amounts->net, $positive->lines),
            array_map(static fn ($amounts): int => $amounts->net, $negative->lines),
        );
        $this->assertSame(
            array_map(static fn ($amounts): int => -$amounts->vat, $positive->lines),
            array_map(static fn ($amounts): int => $amounts->vat, $negative->lines),
        );
        $this->assertSame(-$positive->total->net, $negative->total->net);
        $this->assertSame(-$positive->total->vat, $negative->total->vat);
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

    public function test_the_forint_amounts_of_the_lines_add_up_exactly_to_the_rate_summary_and_the_total(): void
    {
        $converter = new TaxCurrencyConverter('EUR', 'HUF', '366.200000');
        $lines = [
            $this->line(1, 5, 1, 6, 2700),
            $this->line(2, 5, 1, 6, 2700),
            $this->line(3, 5, 1, 6, 2700),
            $this->line(4, 17, 1, 18, 500),
            $this->line(5, 5, 1, 6, 2700),
            $this->line(6, 17, 1, 18, 500),
        ];

        $allocation = $converter->allocate($lines);

        $this->assertSame([19, 18, 18, 63, 18, 62], array_map(static fn ($amounts): int => $amounts->net, $allocation->lines));
        $this->assertSame([4, 4, 4, 4, 3, 3], array_map(static fn ($amounts): int => $amounts->vat, $allocation->lines));
        $this->assertSame(73, $allocation->summary['2700|standard']->net);
        $this->assertSame(15, $allocation->summary['2700|standard']->vat);
        $this->assertSame(125, $allocation->summary['500|standard']->net);
        $this->assertSame(7, $allocation->summary['500|standard']->vat);
        $this->assertSame($converter->vatTotal(VatSummaryLine::group($lines)), $allocation->total->vat);
        $this->assertSame($allocation->total->net + $allocation->total->vat, $allocation->total->gross);
    }

    public function test_the_allocation_invariants_hold_for_many_small_half_value_and_negative_lines(): void
    {
        mt_srand(1612);

        foreach (['366.200000', '391.000000', '0.500000', '342.183456'] as $rate) {
            $converter = new TaxCurrencyConverter('EUR', 'HUF', $rate);

            for ($round = 0; $round < 60; $round++) {
                $lines = [];
                $sign = $round % 3 === 0 ? -1 : 1;

                for ($index = 1; $index <= mt_rand(1, 40); $index++) {
                    $basisPoints = [2700, 1800, 500, 0][mt_rand(0, 3)];
                    $net = $sign * mt_rand(0, 3) * 5 + $sign * mt_rand(1, 40);
                    $vat = (int) round($net * $basisPoints / 10000);
                    $lines[] = $this->line($index, $net, $vat, $net + $vat, $basisPoints);
                }

                $allocation = $converter->allocate($lines);
                $groups = [];

                foreach ($lines as $index => $line) {
                    $key = $line->vatRateBasisPoints.'|'.$line->vatRateCode;
                    $groups[$key]['net'] = ($groups[$key]['net'] ?? 0) + $allocation->lines[$index]->net;
                    $groups[$key]['vat'] = ($groups[$key]['vat'] ?? 0) + $allocation->lines[$index]->vat;
                    $this->assertSame($allocation->lines[$index]->net + $allocation->lines[$index]->vat, $allocation->lines[$index]->gross);
                }

                $this->assertCount(count($groups), $allocation->summary);

                foreach ($groups as $key => $sums) {
                    $this->assertSame($sums['net'], $allocation->summary[$key]->net, 'net of '.$key.' at '.$rate);
                    $this->assertSame($sums['vat'], $allocation->summary[$key]->vat, 'vat of '.$key.' at '.$rate);
                }

                $this->assertSame(array_sum(array_column($groups, 'net')), $allocation->total->net);
                $this->assertSame(array_sum(array_column($groups, 'vat')), $allocation->total->vat);
                $this->assertSame($converter->vatTotal(VatSummaryLine::group($lines)), $allocation->total->vat);
            }
        }
    }

    public function test_a_line_is_never_moved_more_than_one_forint_from_its_exact_value(): void
    {
        $converter = new TaxCurrencyConverter('EUR', 'HUF', '366.200000');
        $lines = array_map(fn (int $id): InvoiceLineData => $this->line($id, 5, 1, 6, 2700), range(1, 11));

        foreach ($converter->allocate($lines)->lines as $index => $amounts) {
            $this->assertLessThanOrEqual(1.0, abs($amounts->net - 5 * 3.662));
            $this->assertLessThanOrEqual(1.0, abs($amounts->vat - 1 * 3.662));
        }
    }

    private function line(int $id, int $net, int $vat, int $gross, int $basisPoints): InvoiceLineData
    {
        return new InvoiceLineData($id, 'Item '.$id, '1', $net, $basisPoints, $net, $vat, $gross, 'db', 'standard');
    }
}
