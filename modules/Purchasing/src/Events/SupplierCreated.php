<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Events;

use Carbon\CarbonImmutable;

final readonly class SupplierCreated
{
    public function __construct(
        public int $tenantId,
        public int $supplierId,
        public string $name,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, supplier_id: int, name: string, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'supplier_id' => $this->supplierId,
            'name' => $this->name,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
