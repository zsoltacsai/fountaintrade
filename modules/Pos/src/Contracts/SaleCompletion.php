<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use Carbon\CarbonImmutable;

final readonly class SaleCompletion
{
    public function __construct(
        public CarbonImmutable $completedAt,
        public int $grossTotal,
    ) {}
}
