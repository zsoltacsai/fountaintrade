<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use Brick\Math\BigDecimal;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Inventory\Contracts\StockLevelReader;

final readonly class FeedStockLookup
{
    public function __construct(private StockLevelReader $stock) {}

    /**
     * @param  list<ProductData>  $products
     * @return array<int, bool>
     */
    public function inStock(array $products): array
    {
        return array_map(static fn (BigDecimal $total): bool => $total->isPositive(), $this->totals($products));
    }

    /**
     * @param  list<ProductData>  $products
     * @return array<int, BigDecimal>
     */
    public function totals(array $products): array
    {
        if ($products === []) {
            return [];
        }

        $totals = [];

        foreach ($this->stock->levelsFor(array_map(static fn (ProductData $product): int => $product->id, $products)) as $level) {
            $totals[$level->productId] = ($totals[$level->productId] ?? BigDecimal::zero())->plus(BigDecimal::of($level->quantity));
        }

        return $totals;
    }
}
