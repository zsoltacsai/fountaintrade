<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Services;

use FountainTrade\Purchasing\Events\SupplierCreated;
use FountainTrade\Purchasing\Events\SupplierUpdated;
use FountainTrade\Purchasing\Models\Supplier;
use Illuminate\Support\Facades\DB;

final readonly class SupplierWriter
{
    /**
     * @param  array{name: string, tax_number?: string|null, email?: string|null, phone?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool}  $attributes
     */
    public function create(array $attributes, ?int $actorId, ?int $importRunId = null): Supplier
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $attributes, $actorId, $importRunId): Supplier {
            $supplier = Supplier::query()->create([
                'name' => $attributes['name'],
                'tax_number' => $attributes['tax_number'] ?? null,
                'tax_number_key' => SupplierInputNormalizer::taxNumberKey($attributes['tax_number'] ?? null),
                'email' => $attributes['email'] ?? null,
                'phone' => $attributes['phone'] ?? null,
                'country_code' => $attributes['country_code'] ?? null,
                'postal_code' => $attributes['postal_code'] ?? null,
                'city' => $attributes['city'] ?? null,
                'address_line' => $attributes['address_line'] ?? null,
                'notes' => $attributes['notes'] ?? null,
                'active' => $attributes['active'] ?? true,
            ]);

            $event = new SupplierCreated(
                tenantId: $supplier->tenant_id,
                supplierId: $supplier->id,
                name: $supplier->name,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
                importRunId: $importRunId,
            );

            $connection->afterCommit(static fn () => event($event));

            return $supplier;
        });
    }

    /**
     * @param  array{name: string, tax_number?: string|null, email?: string|null, phone?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool}  $attributes
     */
    public function update(Supplier $supplier, array $attributes, ?int $actorId, ?int $importRunId = null): Supplier
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $supplier, $attributes, $actorId, $importRunId): Supplier {
            $supplier->fill([
                'name' => $attributes['name'],
                'tax_number' => $attributes['tax_number'] ?? null,
                'tax_number_key' => SupplierInputNormalizer::taxNumberKey($attributes['tax_number'] ?? null),
                'email' => $attributes['email'] ?? null,
                'phone' => $attributes['phone'] ?? null,
                'country_code' => $attributes['country_code'] ?? null,
                'postal_code' => $attributes['postal_code'] ?? null,
                'city' => $attributes['city'] ?? null,
                'address_line' => $attributes['address_line'] ?? null,
                'notes' => $attributes['notes'] ?? null,
            ]);

            if (array_key_exists('active', $attributes)) {
                $supplier->active = $attributes['active'];
            }

            $supplier->save();

            $event = new SupplierUpdated(
                tenantId: $supplier->tenant_id,
                supplierId: $supplier->id,
                name: $supplier->name,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
                importRunId: $importRunId,
            );

            $connection->afterCommit(static fn () => event($event));

            return $supplier;
        });
    }
}
