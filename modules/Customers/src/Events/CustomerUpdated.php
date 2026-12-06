<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Events;

use Carbon\CarbonImmutable;
use FountainTrade\Customers\Contracts\CustomerType;

final readonly class CustomerUpdated
{
    public function __construct(
        public int $tenantId,
        public int $customerId,
        public string $name,
        public CustomerType $type,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
        public ?int $importRunId = null,
    ) {}

    /**
     * @return array{tenant_id: int, customer_id: int, name: string, type: string, actor_id: int|null, occurred_at: string, import_run_id?: int}
     */
    public function toAuditContext(): array
    {
        $context = [
            'tenant_id' => $this->tenantId,
            'customer_id' => $this->customerId,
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
