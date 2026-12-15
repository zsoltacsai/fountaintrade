<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;

final readonly class LinePricing
{
    /**
     * @param  array{unit_price: string, vat_rate_code: string, price_basis?: string|null}  $line
     */
    public function resolve(?ProductData $product, array $line, string $currency): PricedLine
    {
        $clientBasis = ($line['price_basis'] ?? 'net') === 'gross' ? 'gross' : 'net';
        $clientCode = strtolower(trim($line['vat_rate_code']));
        $clientPrice = str_replace(',', '.', trim($line['unit_price']));

        $catalogPrice = $product->salePriceGross ?? $product?->salePriceNet;

        if ($product === null || $catalogPrice === null) {
            return new PricedLine($clientPrice, $clientBasis, $clientCode, $product !== null, false);
        }

        $catalogBasis = $product->salePriceGross !== null ? 'gross' : 'net';
        $catalogCode = $product->vatRateCode === null ? $clientCode : strtolower($product->vatRateCode);

        $mismatch = $clientBasis !== $catalogBasis
            || $clientCode !== $catalogCode
            || $catalogPrice->currencyCode() !== $currency
            || $catalogPrice->minorAmount() !== Money::ofMajor($clientPrice, $currency, RoundingRule::HalfUp)->minorAmount();

        return new PricedLine($catalogPrice->majorAmount(), $catalogBasis, $catalogCode, false, $mismatch);
    }
}
