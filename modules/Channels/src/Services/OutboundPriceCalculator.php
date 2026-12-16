<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Channels\Contracts\OutboundPrice;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\ProductLink;

final readonly class OutboundPriceCalculator
{
    public const int MAX_MINOR = 999_999_999_999_999;

    /**
     * @return OutboundPrice|string  the price to send or the error code
     */
    public function calculate(Connection $connection, ProductLink $link, ?ProductData $product): OutboundPrice|string
    {
        if ($connection->prices_include_tax === null) {
            return 'price_basis_unknown';
        }

        $basis = $connection->prices_include_tax ? PriceBasis::Gross : PriceBasis::Net;
        $money = $product === null ? null : ($basis === PriceBasis::Gross ? $product->salePriceGross : $product->salePriceNet);

        if ($money === null) {
            return 'price_missing';
        }

        if ($connection->store_currency === null || $money->currency->code !== $connection->store_currency) {
            return 'currency_mismatch';
        }

        if ($money->amount < 0 || $money->amount > self::MAX_MINOR) {
            return 'price_out_of_range';
        }

        return new OutboundPrice((string) $link->external_id, $money->amount, $money->currency->code, $basis, $link->external_parent_id);
    }

    public function hash(OutboundPrice $price): string
    {
        return sha1($price->amountMinor.'|'.$price->currencyCode.'|'.$price->basis->value);
    }
}
