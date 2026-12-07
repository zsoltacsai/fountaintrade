<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Events;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\PaymentMethod;

final readonly class SaleCompleted
{
    public function __construct(
        public int $tenantId,
        public int $saleId,
        public int $locationId,
        public ?int $customerId,
        public string $currencyCode,
        public PaymentMethod $paymentMethod,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public int $roundingTotal,
        public int $manualLineCount,
        public int $manualGrossTotal,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, sale_id: int, location_id: int, customer_id: int|null, currency: string, payment_method: string, net_total: int, vat_total: int, gross_total: int, rounding_total: int, manual_line_count: int, manual_gross_total: int, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'sale_id' => $this->saleId,
            'location_id' => $this->locationId,
            'customer_id' => $this->customerId,
            'currency' => $this->currencyCode,
            'payment_method' => $this->paymentMethod->value,
            'net_total' => $this->netTotal,
            'vat_total' => $this->vatTotal,
            'gross_total' => $this->grossTotal,
            'rounding_total' => $this->roundingTotal,
            'manual_line_count' => $this->manualLineCount,
            'manual_gross_total' => $this->manualGrossTotal,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
