<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final readonly class SaleWindow
{
    public function __construct(
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {
        if ($endsAt < $startsAt) {
            throw new InvalidArgumentException('A sale window must not end before it starts.');
        }
    }
}
