<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Contracts;

use Carbon\CarbonImmutable;

final readonly class PurchaseReceiptData
{
    /**
     * @param  list<PurchaseReceiptLineData>  $lines
     */
    public function __construct(
        public int $id,
        public int $tenantId,
        public ?int $supplierId,
        public ?string $supplierName,
        public int $locationId,
        public string $currencyCode,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public ?string $note,
        public ?int $actorId,
        public CarbonImmutable $receivedAt,
        public array $lines,
        public ?int $orderId = null,
        public ?string $deliveryNoteNumber = null,
        public ?CarbonImmutable $reversedAt = null,
    ) {}
}
