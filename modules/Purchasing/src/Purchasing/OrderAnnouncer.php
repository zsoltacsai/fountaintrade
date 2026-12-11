<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Purchasing\Events\PurchaseOrderChanged;
use FountainTrade\Purchasing\Models\Order;
use Illuminate\Database\Connection;

final readonly class OrderAnnouncer
{
    public function announce(Connection $connection, Order $order, string $action, ?OrderStatus $previous, ?int $actorId, ?string $reason = null): void
    {
        $event = new PurchaseOrderChanged(
            action: $action,
            tenantId: $order->tenant_id,
            orderId: $order->id,
            number: $order->number,
            status: $order->status->value,
            previousStatus: $previous?->value,
            supplierId: $order->supplier_id,
            locationId: $order->location_id,
            currencyCode: $order->currency_code,
            netTotal: $order->net_total,
            vatTotal: $order->vat_total,
            grossTotal: $order->gross_total,
            actorId: $actorId,
            occurredAt: now()->toImmutable(),
            reason: $reason,
        );

        $connection->afterCommit(static fn () => event($event));
    }
}
