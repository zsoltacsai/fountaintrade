<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Events;

use Carbon\CarbonImmutable;

final readonly class InvoiceIssued
{
    public function __construct(
        public int $tenantId,
        public int $invoiceId,
        public string $invoiceNumber,
        public string $buyerName,
        public string $currencyCode,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{tenant_id: int, invoice_id: int, invoice_number: string, buyer_name: string, currency: string, net_total: int, vat_total: int, gross_total: int, actor_id: int|null, occurred_at: string}
     */
    public function toAuditContext(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'invoice_id' => $this->invoiceId,
            'invoice_number' => $this->invoiceNumber,
            'buyer_name' => $this->buyerName,
            'currency' => $this->currencyCode,
            'net_total' => $this->netTotal,
            'vat_total' => $this->vatTotal,
            'gross_total' => $this->grossTotal,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];
    }
}
