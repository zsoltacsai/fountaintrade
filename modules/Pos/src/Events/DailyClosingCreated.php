<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Events;

use Carbon\CarbonImmutable;

final readonly class DailyClosingCreated
{
    public function __construct(
        public int $tenantId,
        public int $closingId,
        public CarbonImmutable $closingDate,
        public ?int $locationId,
        public string $currencyCode,
        public int $salesCount,
        public int $returnsCount,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, closing_id: int, closing_date: string, location_id: int|null, currency: string, sales_count: int, returns_count: int, net_total: int, vat_total: int, gross_total: int, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'closing_id' => $this->closingId,
            'closing_date' => $this->closingDate->toDateString(),
            'location_id' => $this->locationId,
            'currency' => $this->currencyCode,
            'sales_count' => $this->salesCount,
            'returns_count' => $this->returnsCount,
            'net_total' => $this->netTotal,
            'vat_total' => $this->vatTotal,
            'gross_total' => $this->grossTotal,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
