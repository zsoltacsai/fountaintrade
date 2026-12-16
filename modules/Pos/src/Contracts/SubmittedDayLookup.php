<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface SubmittedDayLookup
{
    /**
     * Whether the tenant's day containing the instant was already submitted to the tax authority.
     * Tenant scoped; called inside the sale and return transactions after the tenant share lock,
     * so an implementation must read the latest committed state.
     *
     * @throws MissingTenantContext
     */
    public function isSubmitted(int $locationId, CarbonImmutable $at): bool;
}
