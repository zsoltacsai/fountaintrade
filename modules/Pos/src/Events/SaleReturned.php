<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Events;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Contracts\ReturnType;

final readonly class SaleReturned
{
    public function __construct(
        public int $tenantId,
        public int $returnId,
        public int $saleId,
        public int $locationId,
        public ReturnType $type,
        public PaymentMethod $refundMethod,
        public string $currencyCode,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public int $roundingTotal,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, return_id: int, sale_id: int, location_id: int, type: string, refund_method: string, currency: string, net_total: int, vat_total: int, gross_total: int, rounding_total: int, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'return_id' => $this->returnId,
            'sale_id' => $this->saleId,
            'location_id' => $this->locationId,
            'type' => $this->type->value,
            'refund_method' => $this->refundMethod->value,
            'currency' => $this->currencyCode,
            'net_total' => $this->netTotal,
            'vat_total' => $this->vatTotal,
            'gross_total' => $this->grossTotal,
            'rounding_total' => $this->roundingTotal,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
