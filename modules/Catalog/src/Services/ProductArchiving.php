<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Events\ProductArchived;
use FountainTrade\Catalog\Events\ProductRestored;
use FountainTrade\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

final readonly class ProductArchiving
{
    public function __construct(private ProductQuota $quota) {}

    public function archive(Product $product, ?int $actorId): void
    {
        $connection = DB::connection();

        $connection->transaction(static function () use ($connection, $product, $actorId): void {
            $locked = Product::query()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();

            $event = new ProductArchived(
                tenantId: $locked->tenant_id,
                productId: $locked->id,
                sku: $locked->sku,
                name: $locked->name,
                type: $locked->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
            );

            $locked->delete();

            $connection->afterCommit(static fn () => event($event));
        });
    }

    public function restore(Product $product, ?int $actorId): void
    {
        $connection = DB::connection();

        $connection->transaction(function () use ($connection, $product, $actorId): void {
            $locked = Product::query()->onlyTrashed()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();

            $this->quota->assertRoomForOne('product');
            $locked->restore();

            $event = new ProductRestored(
                tenantId: $locked->tenant_id,
                productId: $locked->id,
                sku: $locked->sku,
                name: $locked->name,
                type: $locked->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
            );

            $connection->afterCommit(static fn () => event($event));
        });
    }
}
