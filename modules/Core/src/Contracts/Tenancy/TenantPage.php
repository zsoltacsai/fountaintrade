<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

final readonly class TenantPage
{
    /**
     * @param  list<TenantSummary>  $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $currentPage,
        public int $lastPage,
        public ?string $previousUrl,
        public ?string $nextUrl,
    ) {}
}
