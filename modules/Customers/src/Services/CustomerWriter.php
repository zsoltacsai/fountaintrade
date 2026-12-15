<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

use Carbon\CarbonInterface;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Events\CustomerCreated;
use FountainTrade\Customers\Events\CustomerUpdated;
use FountainTrade\Customers\Exceptions\CustomerAnonymized;
use FountainTrade\Customers\Exceptions\CustomerChangedMeanwhile;
use FountainTrade\Customers\Models\Customer;
use Illuminate\Support\Facades\DB;

final readonly class CustomerWriter
{
    /**
     * @param  array{name: string, type: CustomerType, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool}  $attributes
     */
    public function create(array $attributes, ?int $actorId, ?int $importRunId = null): Customer
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $attributes, $actorId, $importRunId): Customer {
            $customer = Customer::query()->create([
                'name' => $attributes['name'],
                'type' => $attributes['type'],
                'email' => $attributes['email'] ?? null,
                'phone' => $attributes['phone'] ?? null,
                'tax_number' => $attributes['tax_number'] ?? null,
                'tax_number_key' => CustomerInputNormalizer::taxNumberKey($attributes['tax_number'] ?? null),
                'country_code' => $attributes['country_code'] ?? null,
                'postal_code' => $attributes['postal_code'] ?? null,
                'city' => $attributes['city'] ?? null,
                'address_line' => $attributes['address_line'] ?? null,
                'notes' => $attributes['notes'] ?? null,
                'active' => $attributes['active'] ?? true,
            ]);

            $event = new CustomerCreated(
                tenantId: $customer->tenant_id,
                customerId: $customer->id,
                name: $customer->name,
                type: $customer->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
                importRunId: $importRunId,
            );

            $connection->afterCommit(static fn () => event($event));

            return $customer;
        });
    }

    /**
     * @param  array{name: string, type: CustomerType, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool}  $attributes
     *
     * @throws CustomerAnonymized
     * @throws CustomerChangedMeanwhile
     */
    public function update(Customer $customer, array $attributes, ?int $actorId, ?int $importRunId = null, ?CarbonInterface $expectedUpdatedAt = null): Customer
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $customer, $attributes, $actorId, $importRunId, $expectedUpdatedAt): Customer {
            $customer = Customer::query()->whereKey($customer->getKey())->lockForUpdate()->firstOrFail();

            if ($customer->isAnonymized()) {
                throw new CustomerAnonymized($customer->id);
            }

            if ($expectedUpdatedAt !== null && $customer->updated_at?->getTimestamp() !== $expectedUpdatedAt->getTimestamp()) {
                throw new CustomerChangedMeanwhile($customer->id);
            }

            $customer->fill([
                'name' => $attributes['name'],
                'type' => $attributes['type'],
                'email' => $attributes['email'] ?? null,
                'phone' => $attributes['phone'] ?? null,
                'tax_number' => $attributes['tax_number'] ?? null,
                'tax_number_key' => CustomerInputNormalizer::taxNumberKey($attributes['tax_number'] ?? null),
                'country_code' => $attributes['country_code'] ?? null,
                'postal_code' => $attributes['postal_code'] ?? null,
                'city' => $attributes['city'] ?? null,
                'address_line' => $attributes['address_line'] ?? null,
                'notes' => $attributes['notes'] ?? null,
            ]);

            if (array_key_exists('active', $attributes)) {
                $customer->active = $attributes['active'];
            }

            $customer->save();

            $event = new CustomerUpdated(
                tenantId: $customer->tenant_id,
                customerId: $customer->id,
                name: $customer->name,
                type: $customer->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
                importRunId: $importRunId,
            );

            $connection->afterCommit(static fn () => event($event));

            return $customer;
        });
    }
}
