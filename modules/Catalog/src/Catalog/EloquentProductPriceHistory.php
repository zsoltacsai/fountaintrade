<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Catalog;

use FountainTrade\Catalog\Contracts\PriceChangeData;
use FountainTrade\Catalog\Contracts\PriceChangeSource;
use FountainTrade\Catalog\Contracts\ProductPriceHistory;
use FountainTrade\Catalog\Models\ProductPriceChange;
use FountainTrade\Core\Contracts\Money\Money;

final readonly class EloquentProductPriceHistory implements ProductPriceHistory
{
    public function forProduct(int|string $productId, int $limit = 20): array
    {
        return array_values(ProductPriceChange::query()
            ->where('product_id', $productId)
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 200)))
            ->get()
            ->map(fn (ProductPriceChange $change): PriceChangeData => new PriceChangeData(
                id: $change->id,
                productId: $change->product_id,
                salePriceNet: $this->money($change->sale_price_net, $change->price_currency),
                salePriceGross: $this->money($change->sale_price_gross, $change->price_currency),
                purchasePriceNet: $this->money($change->purchase_price_net, $change->price_currency),
                vatRateCode: $change->vat_rate_code,
                source: PriceChangeSource::from($change->source),
                actorId: $change->actor_id,
                importRunId: $change->import_run_id,
                recordedAt: ($change->created_at ?? now())->toImmutable(),
            ))
            ->all());
    }

    private function money(?int $minor, ?string $currency): ?Money
    {
        return $minor === null || $currency === null ? null : Money::ofMinor($minor, $currency);
    }
}
