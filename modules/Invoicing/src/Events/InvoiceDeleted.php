<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Events;

use Carbon\CarbonImmutable;

final readonly class InvoiceDeleted
{
    public function __construct(
        public int $tenantId,
        public int $invoiceId,
        public string $buyerName,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, invoice_id: int, buyer_name: string, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'invoice_id' => $this->invoiceId,
            'buyer_name' => $this->buyerName,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
