<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use FountainTrade\Billing\Contracts\PriceLine;
use FountainTrade\Billing\Contracts\PriceQuote;

final class QuotePresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(PriceQuote $quote): array
    {
        return [
            'currency' => $quote->currency,
            'cycle' => $quote->cycle->value,
            'price_version' => $quote->priceVersion,
            'lines' => array_map(static fn (PriceLine $line): array => [
                'type' => $line->itemType,
                'slug' => $line->slug,
                'included' => $line->included,
                'amount' => $line->amount->jsonSerialize(),
            ], $quote->lines),
            'subtotal' => $quote->subtotal->jsonSerialize(),
            'discount' => $quote->discount->jsonSerialize(),
            'total' => $quote->total->jsonSerialize(),
        ];
    }
}
