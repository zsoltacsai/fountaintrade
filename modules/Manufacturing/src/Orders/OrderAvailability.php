<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

use Carbon\CarbonImmutable;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLots;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use FountainTrade\Manufacturing\Support\TenantClock;

final readonly class OrderAvailability
{
    public function __construct(private StockLedger $ledger, private StockLots $lots, private ModuleGate $gate, private TenantClock $clock, private OrderReservations $reservations) {}

    /**
     * @return array<int, array{required: string, consumed: string, remaining: string, on_hand: string, expired: string, reserved: string, free: string, shortage: string}>
     */
    public function for(ProductionOrder $order, ?CarbonImmutable $today = null): array
    {
        if (! $this->gate->enabled(ProductionOrderWriter::FLAG)) {
            return [];
        }

        $order->loadMissing('components');
        $today ??= $this->clock->today();
        $reserved = $this->reservations->reservedAt($order->location_id, $order->id);
        $result = [];

        foreach ($order->components as $component) {
            $productId = $component->component_product_id;
            $level = $this->ledger->level($order->location_id, $productId);
            $stock = $level === null ? 0 : Quantity::toMillis($level->quantity);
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
