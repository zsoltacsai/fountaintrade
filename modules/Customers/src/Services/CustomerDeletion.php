<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

use FountainTrade\Customers\Events\CustomerDeleted;
use FountainTrade\Customers\Models\Customer;
use Illuminate\Support\Facades\DB;

final readonly class CustomerDeletion
{
    public function delete(Customer $customer, ?int $actorId): void
    {
        $connection = DB::connection();

        $connection->transaction(static function () use ($connection, $customer, $actorId): void {
            $lockedCustomer = Customer::query()
                ->whereKey($customer->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $event = new CustomerDeleted(
                tenantId: $lockedCustomer->tenant_id,
                customerId: $lockedCustomer->id,
                name: $lockedCustomer->name,
                type: $lockedCustomer->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
            );

            $lockedCustomer->delete();

            $connection->afterCommit(static fn () => event($event));
        });
    }
}
