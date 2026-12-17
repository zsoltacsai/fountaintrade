<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Carbon\CarbonImmutable;

final readonly class ManualExchangeRate
{
    public function __construct(
        public string $rate,
        public string $sourceName,
        public CarbonImmutable $date,
    ) {}
}
