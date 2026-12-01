<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface SaleDirectory
{
    /**
     * @throws MissingTenantContext
     */
    public function find(int|string $id): ?SaleData;

    /**
     * @return list<SaleData>
     *
     * @throws MissingTenantContext
     */
    public function recent(int $limit = 20): array;
}
