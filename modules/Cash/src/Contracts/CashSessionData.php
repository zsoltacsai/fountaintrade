<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Contracts;

use Carbon\CarbonImmutable;

final readonly class CashSessionData
{
    public function __construct(
        public int $id,
        public int $tenantId,
        public int $registerId,
        public CashSessionStatus $status,
        public int $openingFloat,
        public int $expectedCash,
        public ?int $countedCash,
        public ?int $difference,
        public ?int $openedBy,
        public CarbonImmutable $openedAt,
        public ?int $closedBy,
        public ?CarbonImmutable $closedAt,
    ) {}
}
