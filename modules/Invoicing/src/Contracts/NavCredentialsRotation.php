<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use Carbon\CarbonImmutable;

final readonly class NavCredentialsRotation
{
    public function __construct(
        public ?CarbonImmutable $changedAt,
        public ?CarbonImmutable $verifiedAt,
    ) {}
}
