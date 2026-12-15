<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

use FountainTrade\Core\Contracts\Import\ImportRevertGuards;
use FountainTrade\Customers\Events\CustomerDeleted;
use FountainTrade\Customers\Exceptions\CustomerReferenced;
use FountainTrade\Customers\Models\Customer;
use Illuminate\Support\Facades\DB;

final readonly class CustomerDeletion
{
    public function __construct(private ImportRevertGuards $guards) {}

    /**
     * @throws CustomerReferenced
     */
    public function delete(Customer $customer, ?int $actorId): void
    {
        $connection = DB::connection();
        $guards = $this->guards;

        $connection->transaction(static function () use ($connection, $customer, $actorId, $guards): void {
            $lockedCustomer = Customer::query()
                ->whereKey($customer->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($guards->isReferenced('customers', $lockedCustomer->id)) {
                throw new CustomerReferenced($lockedCustomer->id);
            }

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
