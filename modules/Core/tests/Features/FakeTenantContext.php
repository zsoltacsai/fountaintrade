<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Features;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;

final class FakeTenantContext implements TenantContext
{
    /**
     * @param  list<string>  $tenants
     */
    public function __construct(
        public ?string $current = null,
        public array $tenants = [],
    ) {}

    public function currentTenantId(): ?string
    {
        return $this->current;
    }

    public function exists(string $tenantId): bool
    {
        return in_array($tenantId, $this->tenants, true);
    }
}
