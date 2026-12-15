<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Events;

use Carbon\CarbonImmutable;

final readonly class PurchaseOrderChanged
{
    public const string CREATED = 'created';

    public const string UPDATED = 'updated';

    public const string PLACED = 'placed';

    public const string CANCELLED = 'cancelled';

    public const string PARTIALLY_RECEIVED = 'partially_received';

    public const string RECEIVED = 'received';

    public const string CLOSED_SHORT = 'closed_short';

    public const string RECEIPT_REVERSED = 'receipt_reversed';

    public function __construct(
        public string $action,
        public int $tenantId,
        public int $orderId,
        public int $number,
        public string $status,
        public ?string $previousStatus,
        public ?int $supplierId,
        public int $locationId,
        public string $currencyCode,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
        public ?string $reason = null,
    ) {}

    /**
     * @return array{tenant_id: int, order_id: int, number: int, status: string, previous_status: string|null, supplier_id: int|null, location_id: int, currency: string, net_total: int, vat_total: int, gross_total: int, actor_id: int|null, occurred_at: string, reason?: string}
     */
    public function toAuditContext(): array
    {
        $context = [
            'tenant_id' => $this->tenantId,
            'order_id' => $this->orderId,
            'number' => $this->number,
            'status' => $this->status,
            'previous_status' => $this->previousStatus,
            'supplier_id' => $this->supplierId,
            'location_id' => $this->locationId,
            'currency' => $this->currencyCode,
            'net_total' => $this->netTotal,
            'vat_total' => $this->vatTotal,
            'gross_total' => $this->grossTotal,
            'actor_id' => $this->actorId,
            'occurred_at' => $this->occurredAt->toIso8601String(),
        ];

        if ($this->reason !== null) {
            $context['reason'] = $this->reason;
        }

        return $context;
    }
}
