<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

final readonly class ProductWriter
{
    /**
     * @param  array{sku: string, name: string, type: ProductType, category_id?: int|null, description?: string|null, active?: bool}  $attributes
     */
    public function create(array $attributes, ?int $actorId, ?int $importRunId = null): Product
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $attributes, $actorId, $importRunId): Product {
            $product = Product::query()->create([
                'sku' => $attributes['sku'],
                'name' => $attributes['name'],
                'type' => $attributes['type'],
                'category_id' => $attributes['category_id'] ?? null,
                'description' => $attributes['description'] ?? null,
                'active' => $attributes['active'] ?? true,
            ]);

            $event = new ProductCreated(
                tenantId: $product->tenant_id,
                productId: $product->id,
                sku: $product->sku,
                name: $product->name,
                type: $product->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
                importRunId: $importRunId,
            );

            $connection->afterCommit(static fn () => event($event));

            return $product;
        });
    }

    /**
     * @param  array{sku: string, name: string, type: ProductType, category_id?: int|null, description?: string|null, active?: bool}  $attributes
     */
    public function update(Product $product, array $attributes, ?int $actorId, ?int $importRunId = null): Product
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $product, $attributes, $actorId, $importRunId): Product {
            $product->fill([
                'sku' => $attributes['sku'],
                'name' => $attributes['name'],
                'type' => $attributes['type'],
                'description' => $attributes['description'] ?? null,
            ]);

            if (array_key_exists('category_id', $attributes)) {
                $product->category_id = $attributes['category_id'];
            }

            if (array_key_exists('active', $attributes)) {
                $product->active = $attributes['active'];
            }

            $product->save();

            $event = new ProductUpdated(
                tenantId: $product->tenant_id,
                productId: $product->id,
                sku: $product->sku,
                name: $product->name,
                type: $product->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
                importRunId: $importRunId,
            );

            $connection->afterCommit(static fn () => event($event));

            return $product;
        });
    }
}
