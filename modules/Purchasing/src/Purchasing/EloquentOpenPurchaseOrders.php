<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Purchasing\Contracts\OpenPurchaseOrders;
use FountainTrade\Purchasing\Models\Order;

final readonly class EloquentOpenPurchaseOrders implements OpenPurchaseOrders
{
    public function count(): int
    {
        return Order::query()
            ->whereIn('status', [OrderStatus::Ordered, OrderStatus::PartiallyReceived])
            ->count();
    }
}
