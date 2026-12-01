<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Contracts;

use Carbon\CarbonImmutable;

final readonly class CashSessionSummaryData
{
    public function __construct(
        public int $sessionId,
        public int $registerId,
        public string $registerName,
        public int $locationId,
        public CashSessionStatus $status,
        public int $openingFloat,
        public int $expectedCash,
        public ?int $countedCash,
        public ?int $difference,
        public CarbonImmutable $openedAt,
        public ?CarbonImmutable $closedAt,
    ) {}
}
