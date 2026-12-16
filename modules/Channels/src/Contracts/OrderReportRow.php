<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use Carbon\CarbonImmutable;

final readonly class OrderReportRow
{
    public function __construct(
        public int $orderId,
        public int $connectionId,
        public string $number,
        public string $status,
        public string $currencyCode,
        public int $netTotalMinor,
        public int $taxTotalMinor,
        public int $grossTotalMinor,
        public CarbonImmutable $placedAt,
        public ?CarbonImmutable $approvedAt,
    ) {}
}
