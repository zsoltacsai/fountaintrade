<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

use Carbon\CarbonImmutable;

final readonly class CompletionReportRow
{
    public function __construct(
        public int $completionId,
        public int $orderId,
        public int $orderNumber,
        public string $type,
        public int $productId,
        public int $locationId,
        public string $goodQuantity,
        public string $scrapQuantity,
        public ?string $lotNumber,
        public CarbonImmutable $occurredAt,
        public ?string $currencyCode,
        public ?int $totalCost,
        public ?string $unitCost,
        public ?bool $costIncomplete,
    ) {}
}
