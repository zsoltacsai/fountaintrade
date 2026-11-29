<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

final readonly class TenantStats
{
    /**
     * @param  array<string, int>  $planUsage
     */
    public function __construct(
        public int $total,
        public int $active,
        public int $trial,
        public int $suspended,
        public int $users,
        public int $plans,
        public array $planUsage,
    ) {}
}
