<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class OutboundPrice
{
    public function __construct(
        public string $externalId,
        public int $amountMinor,
        public string $currencyCode,
        public PriceBasis $basis,
        public ?string $externalParentId = null,
    ) {}
}
