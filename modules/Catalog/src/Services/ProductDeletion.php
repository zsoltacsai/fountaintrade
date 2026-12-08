<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Catalog\Events\ProductVariantDeleted;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

final readonly class ProductDeletion
{
    public function delete(Product $product, ?int $actorId): void
    {
        $connection = DB::connection();

        $connection->transaction(static function () use ($connection, $product, $actorId): void {
            $lockedProduct = Product::query()
                ->withTrashed()
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $variants = $lockedProduct->variants()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $occurredAt = now()->toImmutable();
            $tenantId = $lockedProduct->tenant_id;

            $variantEvents = $variants
                ->map(static fn (ProductVariant $variant): ProductVariantDeleted => new ProductVariantDeleted(
                    tenantId: $tenantId,
                    productId: $lockedProduct->id,
                    variantId: $variant->id,
                    sku: $variant->sku,
                    name: $variant->name,
                    size: $variant->size,
                    color: $variant->color,
                    active: $variant->active,
                    actorId: $actorId,
                    occurredAt: $occurredAt,
                ))
                ->all();

            $productEvent = new ProductDeleted(
                tenantId: $tenantId,
                productId: $lockedProduct->id,
                sku: $lockedProduct->sku,
                name: $lockedProduct->name,
                type: $lockedProduct->type,
                actorId: $actorId,
                occurredAt: $occurredAt,
            );

            $lockedProduct->forceDelete();

            $connection->afterCommit(static function () use ($variantEvents, $productEvent): void {
                foreach ($variantEvents as $variantEvent) {
                    event($variantEvent);
                }

                event($productEvent);
            });
        });
    }
}
