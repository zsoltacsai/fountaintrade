<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Events;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductType;

final readonly class ProductCreated
{
    public function __construct(
        public int $tenantId,
        public int $productId,
        public string $sku,
        public string $name,
        public ProductType $type,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
        public ?int $importRunId = null,
    ) {}

    /**
     * @return array{tenant_id: int, product_id: int, sku: string, name: string, type: string, actor_id: int|null, occurred_at: string, import_run_id?: int}
     */
    public function toAuditContext(): array
    {
        $context = [
            'tenant_id' => $this->tenantId,
            'product_id' => $this->productId,
            'sku' => $this->sku,
            'name' => $this->name,
            'type' => $this->type->value,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];

        if ($this->importRunId !== null) {
            $context['import_run_id'] = $this->importRunId;
        }

        return $context;
    }
}
