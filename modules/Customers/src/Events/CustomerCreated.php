<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Events;

use Carbon\CarbonImmutable;
use FountainTrade\Customers\Contracts\CustomerType;

final readonly class CustomerCreated
{
    public function __construct(
        public int $tenantId,
        public int $customerId,
        public string $name,
        public CustomerType $type,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, customer_id: int, name: string, type: string, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'customer_id' => $this->customerId,
            'name' => $this->name,
            'type' => $this->type->value,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
