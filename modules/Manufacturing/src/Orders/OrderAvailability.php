<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

use Carbon\CarbonImmutable;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLots;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\ProductionOrderComponent;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;

final readonly class OrderAvailability
{
    public function __construct(private StockLedger $ledger, private StockLots $lots, private ModuleGate $gate) {}

    /**
     * @return array<int, array{required: string, consumed: string, remaining: string, on_hand: string, expired: string, reserved: string, free: string, shortage: string}>
     */
    public function for(ProductionOrder $order, ?CarbonImmutable $today = null): array
    {
        if (! $this->gate->enabled(ProductionOrderWriter::FLAG)) {
            return [];
        }

        $order->loadMissing('components');
        $today ??= CarbonImmutable::today();
        $onHand = [];

        foreach ($this->ledger->levelsAt($order->location_id) as $level) {
            $onHand[$level->productId] = Quantity::toMillis($level->quantity);
        }

        $reserved = $this->reservedByOthers($order);
        $result = [];

        foreach ($order->components as $component) {
            $productId = $component->component_product_id;
            $stock = $onHand[$productId] ?? 0;
            $expired = $stock > 0 ? $this->expired($order->location_id, $productId, $today) : 0;
            $required = Quantity::toMillis($component->required_quantity);
            $remaining = max(0, $required - Quantity::toMillis($component->consumed_quantity));
            $free = max(0, $stock - $expired - ($reserved[$productId] ?? 0));
            $result[$productId] = [
                'required' => Quantity::fromMillis($required),
                'consumed' => $component->consumed_quantity,
                'remaining' => Quantity::fromMillis($remaining),
                'on_hand' => Quantity::fromMillis($stock),
                'expired' => Quantity::fromMillis($expired),
                'reserved' => Quantity::fromMillis($reserved[$productId] ?? 0),
                'free' => Quantity::fromMillis($free),
                'shortage' => Quantity::fromMillis(max(0, $remaining - $free)),
            ];
        }

        return $result;
    }

    /**
     * @return array<int, int>
     */
    private function reservedByOthers(ProductionOrder $order): array
    {
        $open = array_map(static fn (ProductionOrderStatus $status): string => $status->value, ProductionOrderStatus::openStatuses());
        $reserved = [];

        $components = ProductionOrderComponent::query()
            ->whereIn('order_id', ProductionOrder::query()
                ->where('location_id', $order->location_id)
                ->where('id', '!=', $order->id)
                ->whereIn('status', $open)
                ->select('id'))
            ->get(['component_product_id', 'required_quantity', 'consumed_quantity']);

        foreach ($components as $component) {
            $remaining = max(0, Quantity::toMillis($component->required_quantity) - Quantity::toMillis($component->consumed_quantity));
            $reserved[$component->component_product_id] = ($reserved[$component->component_product_id] ?? 0) + $remaining;
        }

        return $reserved;
    }

    private function expired(int $locationId, int $productId, CarbonImmutable $today): int
    {
        $total = 0;

        foreach ($this->lots->forProduct($locationId, $productId) as $lot) {
            if ($lot->expiresOn !== null && $lot->expiresOn < $today->toDateString()) {
                $total += Quantity::toMillis($lot->quantity);
            }
        }

        return $total;
    }
}
