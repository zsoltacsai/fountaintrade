<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

final readonly class ClosingCashSessionSummary
{
    public function __construct(
        public int $sessionId,
        public int $registerId,
        public string $registerName,
        public int $locationId,
        public string $status,
        public int $openingFloat,
        public int $expectedCash,
        public ?int $countedCash,
        public ?int $difference,
    ) {}
}
