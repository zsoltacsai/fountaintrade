<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Events;

use Carbon\CarbonImmutable;

final readonly class InvoiceProviderSelected
{
    public function __construct(
        public int $tenantId,
        public string $providerCode,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, provider_code: string, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'provider_code' => $this->providerCode,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
