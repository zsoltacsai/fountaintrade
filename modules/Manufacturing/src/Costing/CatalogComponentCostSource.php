<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Costing;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\ProductionOrder;

final readonly class CatalogComponentCostSource implements ComponentCostSource
{
    public function __construct(private ProductCatalog $products) {}

    public function unitCosts(array $productIds): array
    {
        $ids = array_values(array_unique($productIds));
        $result = [];
        $catalog = $this->products->findMany($ids);

        foreach ($ids as $id) {
            $own = $this->lastProduced($id);

            if ($own !== null) {
                $result[$id] = $own;

                continue;
            }

            $price = ($catalog[$id] ?? null)?->purchasePriceNet;

            if ($price !== null) {
                $result[$id] = new ComponentUnitCost(bcadd((string) $price->minorAmount(), '0', 4), $price->currencyCode());
            }
        }

        return $result;
    }

    private function lastProduced(int $productId): ?ComponentUnitCost
    {
        $completion = Completion::query()
            ->where('type', 'completion')
            ->where('unit_cost', '>', 0)
            ->whereNotNull('currency_code')
            ->whereIn('order_id', ProductionOrder::query()->where('product_id', $productId)->select('id'))
            ->whereNotIn('id', Completion::query()->whereNotNull('reverses_id')->select('reverses_id'))
            ->orderByDesc('id')
            ->first();

        if ($completion === null || ! is_numeric($completion->unit_cost) || $completion->currency_code === null) {
            return null;
        }

        return new ComponentUnitCost(bcadd($completion->unit_cost, '0', 4), $completion->currency_code, $completion->cost_incomplete);
    }
}
