<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface SaleComponentResolver
{
    /**
     * @return list<SaleComponentLine>|null
     *
     * @throws MissingTenantContext
     * @throws InvalidProduction
     */
    public function resolve(int $productId, string $quantity, ?CarbonImmutable $on = null): ?array;
}
