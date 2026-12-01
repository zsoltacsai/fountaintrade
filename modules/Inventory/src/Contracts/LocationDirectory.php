<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface LocationDirectory
{
    /**
     * @throws MissingTenantContext
     */
    public function find(int|string $id): ?LocationData;

    /**
     * @return list<LocationData>
     *
     * @throws MissingTenantContext
     */
    public function all(): array;
}
