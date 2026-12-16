<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Services;

use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Events\SupplierDeleted;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Purchasing\OrderStatus;
use FountainTrade\Purchasing\Purchasing\TransactionAttempts;
use Illuminate\Support\Facades\DB;

final readonly class SupplierDeletion
{
    public function delete(Supplier $supplier, ?int $actorId): void
    {
        $connection = DB::connection();

        $connection->transaction(static function () use ($connection, $supplier, $actorId): void {
            $locked = Supplier::query()->whereKey($supplier->id)->lockForUpdate()->first();

            if ($locked === null) {
                return;
            }

            $open = Order::query()
                ->where('supplier_id', $locked->id)
                ->whereIn('status', [OrderStatus::Draft, OrderStatus::Ordered, OrderStatus::PartiallyReceived])
                ->lockForUpdate()
                ->exists();

            if ($open) {
                throw InvalidPurchase::supplierHasOpenOrders();
            }

            $event = new SupplierDeleted(
                tenantId: $locked->tenant_id,
                supplierId: $locked->id,
                name: $locked->name,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
            );

            $locked->delete();

            $connection->afterCommit(static fn () => event($event));
        }, TransactionAttempts::CONCURRENT_WRITE);
    }
}
