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
        public ?int $importRunId = null,
    ) {}

    /**
     * @return array{tenant_id: int, supplier_id: int, name: string, actor_id: int|null, occurred_at: string, import_run_id?: int}
     */
    public function toAuditContext(): array
    {
        $context = [
            'tenant_id' => $this->tenantId,
            'supplier_id' => $this->supplierId,
            'name' => $this->name,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];

        if ($this->importRunId !== null) {
            $context['import_run_id'] = $this->importRunId;
        }

        return $context;
    }
}
