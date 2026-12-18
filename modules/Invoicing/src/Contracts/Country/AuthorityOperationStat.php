<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class AuthorityOperationStat
{
    public function __construct(
        public string $operation,
        public int $total,
        public int $failed,
    ) {}

    public function errorRatePercent(): ?float
    {
        return $this->total === 0 ? null : round($this->failed * 100 / $this->total, 1);
    }
}
