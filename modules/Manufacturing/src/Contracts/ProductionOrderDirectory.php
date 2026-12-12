<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface ProductionOrderDirectory
{
    /**
     * @throws MissingTenantContext
     */
    public function find(int $id): ?ProductionOrderData;

    /**
     * @return list<ProductionOrderData>
     *
     * @throws MissingTenantContext
     */
    public function open(): array;

    /**
     * @return list<ProductionOrderData>
     *
     * @throws MissingTenantContext
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array;
}
