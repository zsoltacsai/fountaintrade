<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

final readonly class TenantDetail
{
    /**
     * @param  array<string, mixed>  $settings
     * @param  list<string>  $addons
     * @param  array<string, int|null>  $limitOverrides
     */
    public function __construct(
        public TenantSummary $summary,
        public array $settings,
        public ?string $companyName,
        public ?string $taxNumber,
        public ?string $contactEmail,
        public ?string $phone,
        public array $addons,
        public array $limitOverrides,
    ) {}
}
