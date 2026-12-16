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

        $produced = $this->lastProduced($ids);

        foreach ($ids as $id) {
            $own = $produced[$id] ?? null;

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

    /**
     * @param  list<int>  $productIds
     * @return array<int, ComponentUnitCost>
     */
    private function lastProduced(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $productByOrder = ProductionOrder::query()->whereIn('product_id', $productIds)->pluck('product_id', 'id')->all();

        if ($productByOrder === []) {
            return [];
        }

        $latestPerOrder = Completion::query()
            ->where('type', 'completion')
            ->where('unit_cost', '>', 0)
            ->whereNotNull('currency_code')
            ->whereIn('order_id', array_keys($productByOrder))
            ->whereNotIn('id', Completion::query()->whereNotNull('reverses_id')->select('reverses_id'))
            ->groupBy('order_id')
            ->selectRaw('max(id) as id, order_id')
            ->pluck('id', 'order_id')
            ->all();

        $latestPerProduct = [];

        foreach ($latestPerOrder as $orderId => $completionId) {
            $productId = (int) $productByOrder[$orderId];
            $latestPerProduct[$productId] = max($latestPerProduct[$productId] ?? 0, (int) $completionId);
        }

        $completions = Completion::query()->whereIn('id', array_values($latestPerProduct))->get()->keyBy('id');
        $result = [];

        foreach ($latestPerProduct as $productId => $completionId) {
            $completion = $completions->get($completionId);

            if ($completion === null || ! is_numeric($completion->unit_cost) || $completion->currency_code === null) {
                continue;
            }

            $result[$productId] = new ComponentUnitCost(bcadd($completion->unit_cost, '0', 4), $completion->currency_code, $completion->cost_incomplete);
        }

        return $result;
    }
}
