<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface AssemblableQuantity
{
    /**
     * @throws MissingTenantContext
     */
    public function for(int $productId, int $locationId): ?string;
}
