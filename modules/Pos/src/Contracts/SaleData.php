<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use Carbon\CarbonImmutable;

final readonly class SaleData
{
    /**
     * @param  list<SaleLineData>  $lines
     */
    public function __construct(
        public int $id,
        public ?string $receiptNumber,
        public int $tenantId,
        public int $locationId,
        public ?int $customerId,
        public string $currencyCode,
        public PaymentMethod $paymentMethod,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public int $paidTotal,
        public int $roundingTotal,
        public int $changeTotal,
        public ?string $note,
        public ?int $actorId,
        public CarbonImmutable $completedAt,
        public array $lines,
    ) {}
}
