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
        /** @var list<ProductVariantDeleted|ProductDeleted> $events */
        $events = DB::transaction(static function () use ($product, $actorId): array {
            $lockedProduct = Product::query()
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $variants = $lockedProduct->variants()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $occurredAt = now()->toImmutable();
            $tenantId = $lockedProduct->tenant_id;

            $events = $variants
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

            $events[] = new ProductDeleted(
                tenantId: $tenantId,
                productId: $lockedProduct->id,
                sku: $lockedProduct->sku,
                name: $lockedProduct->name,
                type: $lockedProduct->type,
                actorId: $actorId,
                occurredAt: $occurredAt,
            );

            $lockedProduct->delete();

            return $events;
        });

        foreach ($events as $event) {
            event($event);
        }
    }
}
