<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Services;

use FountainTrade\Purchasing\Events\SupplierDeleted;
use FountainTrade\Purchasing\Models\Supplier;
use Illuminate\Support\Facades\DB;

final readonly class SupplierDeletion
{
    public function delete(Supplier $supplier, ?int $actorId): void
    {
        $connection = DB::connection();

        $connection->transaction(static function () use ($connection, $supplier, $actorId): void {
            $event = new SupplierDeleted(
                tenantId: $supplier->tenant_id,
                supplierId: $supplier->id,
                name: $supplier->name,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
            );

            $supplier->delete();

            $connection->afterCommit(static fn () => event($event));
        });
    }
}
