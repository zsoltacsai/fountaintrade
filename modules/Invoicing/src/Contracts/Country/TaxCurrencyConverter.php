<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;

final readonly class TaxCurrencyConverter
{
    private int $fromDigits;

    private int $toDigits;

    public function __construct(string $currencyCode, string $taxCurrencyCode, private string $rate)
    {
        $this->fromDigits = Currency::of($currencyCode)->fractionDigits;
        $this->toDigits = Currency::of($taxCurrencyCode)->fractionDigits;
    }

    public function convert(int $minorAmount): int
    {
        return $this->convertToScale($minorAmount, $this->toDigits)->getUnscaledValue()->toInt();
    }

    public function convertToScale(int $minorAmount, int $scale): BigDecimal
    {
        return BigDecimal::ofUnscaledValue($minorAmount, $this->fromDigits)
            ->multipliedBy($this->rate)
            ->toScale(max(0, $scale), RoundingMode::HalfUp);
    }

    /**
     * @param  list<InvoiceLineData>  $lines
     */
    public function allocate(array $lines): TaxCurrencyAllocation
    {
        $groups = [];

        foreach ($lines as $index => $line) {
            $groups[TaxCurrencyAllocation::key($line->vatRateBasisPoints, $line->vatRateCode)][] = $index;
        }

        $allocated = [];
        $summary = [];
        $totalNet = 0;
        $totalVat = 0;

        foreach ($groups as $key => $indexes) {
            $nets = array_map(static fn (int $index): int => $lines[$index]->netTotal, $indexes);
            $vats = array_map(static fn (int $index): int => $lines[$index]->vatTotal, $indexes);
            $netTarget = $this->convert(array_sum($nets));
            $vatTarget = $this->convert(array_sum($vats));
            $netParts = $this->distribute($nets, $netTarget);
            $vatParts = $this->distribute($vats, $vatTarget);

            foreach ($indexes as $position => $index) {
                $allocated[$index] = new TaxCurrencyAmounts($netParts[$position], $vatParts[$position]);
            }

            $summary[$key] = new TaxCurrencyAmounts($netTarget, $vatTarget);
            $totalNet += $netTarget;
            $totalVat += $vatTarget;
        }

        ksort($allocated);

        return new TaxCurrencyAllocation(array_values($allocated), $summary, new TaxCurrencyAmounts($totalNet, $totalVat));
    }

    /**
     * @param  list<int>  $minorAmounts
     * @return list<int>
     */
    private function distribute(array $minorAmounts, int $target): array
    {
        if ($target < 0) {
            return array_map(
                static fn (int $part): int => -$part,
                $this->distribute(array_map(static fn (int $minor): int => -$minor, $minorAmounts), -$target),
            );
        }

        $bases = [];
        $fractions = [];

        foreach ($minorAmounts as $position => $minor) {
            $exact = BigDecimal::ofUnscaledValue($minor, $this->fromDigits)->multipliedBy($this->rate);
            $floor = $exact->toScale($this->toDigits, RoundingMode::Floor);
            $bases[$position] = $floor->getUnscaledValue()->toInt();
            $fractions[$position] = $exact->minus($floor);
        }

        $remainder = $target - array_sum($bases);
        $order = array_keys($bases);
        usort($order, static fn (int $left, int $right): int => $fractions[$right]->compareTo($fractions[$left]) ?: $left <=> $right);

        foreach (array_slice($order, 0, max(0, min($remainder, count($order)))) as $position) {
            $bases[$position]++;
        }

        $last = array_key_last($bases);

        if ($last !== null) {
            $bases[$last] += $target - array_sum($bases);
        }

        return array_values($bases);
    }

    /**
     * @param  list<VatSummaryLine>  $summary
     * @return list<int>
     */
    public function vatPerRate(array $summary): array
    {
        return array_map(fn (VatSummaryLine $line): int => $this->convert($line->vatTotal), $summary);
    }

    /**
     * @param  list<VatSummaryLine>  $summary
     */
    public function vatTotal(array $summary): int
    {
        return array_sum($this->vatPerRate($summary));
    }
}
