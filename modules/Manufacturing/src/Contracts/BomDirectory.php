<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface BomDirectory
{
    /**
     * @throws MissingTenantContext
     */
    public function activeFor(int $productId, ?CarbonImmutable $on = null): ?BomData;

    /**
     * @throws MissingTenantContext
     */
    public function find(int $id): ?BomData;

    /**
     * @return list<BomData>
     *
     * @throws MissingTenantContext
     */
    public function whereUsed(int $componentProductId): array;
}
