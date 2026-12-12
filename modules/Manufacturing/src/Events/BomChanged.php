<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Events;

use Carbon\CarbonImmutable;

final readonly class BomChanged
{
    public function __construct(
        public string $action,
        public int $tenantId,
        public int $bomId,
        public int $productId,
        public int $version,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{action: string, tenant_id: int, bom_id: int, product_id: int, version: int, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'action' => $this->action,
            'tenant_id' => $this->tenantId,
            'bom_id' => $this->bomId,
            'product_id' => $this->productId,
            'version' => $this->version,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
