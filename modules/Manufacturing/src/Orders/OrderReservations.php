<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

use FountainTrade\Manufacturing\Models\OrderReservation;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\ProductionOrderComponent;
use FountainTrade\Manufacturing\Support\Quantity;

final readonly class OrderReservations
{
    public function sync(ProductionOrder $order): void
    {
        OrderReservation::query()->where('order_id', $order->id)->delete();

        if (! $order->status->isOpen()) {
            return;
        }

        $components = ProductionOrderComponent::query()->where('order_id', $order->id)->orderBy('component_product_id')->get(['component_product_id', 'required_quantity', 'consumed_quantity']);

        foreach ($components as $component) {
            $remaining = max(0, Quantity::toMillis($component->required_quantity) - Quantity::toMillis($component->consumed_quantity));

            if ($remaining === 0) {
                continue;
            }

            OrderReservation::query()->create([
                'order_id' => $order->id,
                'location_id' => $order->location_id,
                'product_id' => $component->component_product_id,
                'quantity' => Quantity::fromMillis($remaining),
            ]);
        }
    }

    /**
     * @return array<int, int>
     */
    public function reservedAt(int $locationId, ?int $exceptOrderId = null): array
    {
        $query = OrderReservation::query()->where('location_id', $locationId);

        if ($exceptOrderId !== null) {
            $query->where('order_id', '!=', $exceptOrderId);
        }

        $reserved = [];

        foreach ($query->selectRaw('product_id, sum(quantity) as total')->groupBy('product_id')->get() as $row) {
            $reserved[(int) $row->getAttribute('product_id')] = Quantity::toMillis(bcadd((string) $row->getAttribute('total'), '0', 3));
        }

        return $reserved;
    }
}
