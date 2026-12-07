<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use FountainTrade\Catalog\Contracts\PriceChangeData;
use FountainTrade\Catalog\Contracts\ProductPriceHistory;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Core\Contracts\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final readonly class ProductPriceHistoryController
{
    public function __construct(private ProductPriceHistory $history) {}

    public function show(Product $product): JsonResponse
    {
        Gate::authorize('catalog.products.view');

        return response()->json([
            'product_id' => $product->id,
            'changes' => array_map(static fn (PriceChangeData $change): array => [
                'id' => $change->id,
                'sale_price_net' => $change->salePriceNet instanceof Money ? $change->salePriceNet->majorAmount() : null,
                'sale_price_gross' => $change->salePriceGross instanceof Money ? $change->salePriceGross->majorAmount() : null,
                'purchase_price_net' => $change->purchasePriceNet instanceof Money ? $change->purchasePriceNet->majorAmount() : null,
                'currency' => $change->salePriceNet?->currencyCode() ?? $change->salePriceGross?->currencyCode() ?? $change->purchasePriceNet?->currencyCode(),
                'vat_rate_code' => $change->vatRateCode,
                'source' => $change->source->value,
                'actor_id' => $change->actorId,
                'recorded_at' => $change->recordedAt->toIso8601String(),
            ], $this->history->forProduct($product->id, 50)),
        ]);
    }
}
