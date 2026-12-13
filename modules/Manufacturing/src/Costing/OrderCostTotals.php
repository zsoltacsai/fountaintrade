<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Costing;

use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\ProductionOrder;

final class OrderCostTotals
{
    public static function apply(ProductionOrder $order, Completion $completion): void
    {
        if ($completion->currency_code === null) {
            return;
        }

        $order->currency_code = $completion->currency_code;
        $order->material_cost += $completion->material_cost;
        $order->labor_cost += $completion->labor_cost;
        $order->overhead_cost += $completion->overhead_cost;
        $order->by_product_credit += $completion->by_product_credit;
        $order->cost_incomplete = Completion::query()
            ->where('order_id', $order->id)
            ->where('type', 'completion')
            ->where('cost_incomplete', true)
            ->whereNotIn('id', Completion::query()->whereNotNull('reverses_id')->select('reverses_id'))
            ->exists();
    }
}
