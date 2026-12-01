<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface SupplierDirectory
{
    /**
     * @return list<SupplierData>
     *
     * @throws MissingTenantContext
     */
    public function all(): array;

    /**
     * @throws MissingTenantContext
     */
    public function find(int|string $id): ?SupplierData;
}
