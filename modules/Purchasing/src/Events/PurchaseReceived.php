<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Events;

use Carbon\CarbonImmutable;

final readonly class PurchaseReceived
{
    public function __construct(
        public int $tenantId,
        public int $receiptId,
        public ?int $supplierId,
        public int $locationId,
        public string $currencyCode,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
        public ?int $orderId = null,
        public ?string $deliveryNoteOverrideReason = null,
    ) {}

    /**
     * @return array{tenant_id: int, receipt_id: int, supplier_id: int|null, location_id: int, currency: string, net_total: int, vat_total: int, gross_total: int, actor_id: int|null, occurred_at: string, order_id?: int, delivery_note_override_reason?: string}
     */
    public function toAuditContext(): array
    {
        $context = [
            'tenant_id' => $this->tenantId,
            'receipt_id' => $this->receiptId,
            'supplier_id' => $this->supplierId,
            'location_id' => $this->locationId,
            'currency' => $this->currencyCode,
            'net_total' => $this->netTotal,
            'vat_total' => $this->vatTotal,
            'gross_total' => $this->grossTotal,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];

        if ($this->orderId !== null) {
            $context['order_id'] = $this->orderId;
        }

        if ($this->deliveryNoteOverrideReason !== null) {
            $context['delivery_note_override_reason'] = $this->deliveryNoteOverrideReason;
        }

        return $context;
    }
}
