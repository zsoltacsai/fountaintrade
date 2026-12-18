<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Carbon\CarbonImmutable;

final readonly class AuthorityOpenOutage
{
    public function __construct(
        public string $environment,
        public ?int $tenantId,
        public CarbonImmutable $startedAt,
    ) {}
}
