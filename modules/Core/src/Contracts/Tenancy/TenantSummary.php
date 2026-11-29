<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

use Carbon\CarbonImmutable;

final readonly class TenantSummary
{
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public TenantStatus $status,
        public string $countryCode,
        public string $currencyCode,
        public int $usersCount,
        public ?string $planSlug,
        public ?string $planName,
        public ?CarbonImmutable $createdAt,
    ) {}
}
