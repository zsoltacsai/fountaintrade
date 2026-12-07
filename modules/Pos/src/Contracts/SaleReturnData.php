<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use Carbon\CarbonImmutable;

final readonly class SaleReturnData
{
    /**
     * @param  list<SaleReturnLineData>  $lines
     */
    public function __construct(
        public int $id,
        public ?string $receiptNumber,
        public int $tenantId,
        public int $saleId,
        public int $locationId,
        public ReturnType $type,
        public PaymentMethod $refundMethod,
        public string $currencyCode,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public int $roundingTotal,
        public ?string $reason,
        public ?int $actorId,
        public CarbonImmutable $returnedAt,
        public array $lines,
    ) {}
}
