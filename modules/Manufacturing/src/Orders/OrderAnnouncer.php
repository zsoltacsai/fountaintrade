<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Events\ProductionOrderChanged;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use Illuminate\Support\Facades\DB;

final readonly class OrderAnnouncer
{
    public function changed(string $action, ProductionOrder $order, ?ProductionOrderStatus $previous, ?int $actorId): void
    {
        $event = new ProductionOrderChanged(
            $action,
            $order->tenant_id,
            $order->id,
            $order->number,
            $order->status->value,
            $previous?->value,
            $order->product_id,
            $order->location_id,
            $order->planned_quantity,
            $order->completed_quantity,
            $actorId,
            now()->toImmutable(),
        );

        DB::connection()->afterCommit(static function () use ($event): void {
            event($event);
        });
    }
}
