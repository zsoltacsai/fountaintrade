<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Events;

use Carbon\CarbonImmutable;

final readonly class ProductVariantDeleted
{
    public function __construct(
        public int $tenantId,
        public int $productId,
        public int $variantId,
        public string $sku,
        public string $name,
        public ?string $size,
        public ?string $color,
        public bool $active,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, product_id: int, variant_id: int, sku: string, name: string, size: string|null, color: string|null, active: bool, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'product_id' => $this->productId,
            'variant_id' => $this->variantId,
            'sku' => $this->sku,
            'name' => $this->name,
            'size' => $this->size,
            'color' => $this->color,
            'active' => $this->active,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
