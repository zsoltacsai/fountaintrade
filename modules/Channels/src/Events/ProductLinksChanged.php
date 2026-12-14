<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Events;

use Carbon\CarbonImmutable;

final readonly class ProductLinksChanged
{
    public function __construct(
        public int $tenantId,
        public int $connectionId,
        public string $action,
        public int $count,
        public ?int $productId,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, connection_id: int, count: int, product_id: int|null, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'connection_id' => $this->connectionId,
            'count' => $this->count,
            'product_id' => $this->productId,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
