<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use FountainTrade\Core\Contracts\Money\Currency;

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
