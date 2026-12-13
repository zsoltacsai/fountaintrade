<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class OutboundStock
{
    public function __construct(public string $externalId, public string $quantity, public ?string $externalParentId = null) {}
}
