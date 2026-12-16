<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use Carbon\CarbonImmutable;

final readonly class OrderSummary
{
    /**
     * @param  list<string>  $attention
     */
    public function __construct(
        public int $id,
        public int $connectionId,
        public string $number,
        public string $status,
        public string $externalStatus,
        public string $currencyCode,
        public int $grossTotalMinor,
        public array $attention,
        public bool $changedAfterApproval,
        public CarbonImmutable $placedAt,
    ) {}
}
