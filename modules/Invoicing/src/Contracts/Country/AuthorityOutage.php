<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Carbon\CarbonImmutable;

final readonly class AuthorityOutage
{
    public function __construct(
        public CarbonImmutable $startedAt,
        public ?CarbonImmutable $endedAt,
        public ?int $tenantId = null,
    ) {}

    public function ongoing(): bool
    {
        return $this->endedAt === null;
    }
}
