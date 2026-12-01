<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface ReturnDirectory
{
    /**
     * @throws MissingTenantContext
     */
    public function find(int|string $id): ?SaleReturnData;

    /**
     * @return list<SaleReturnData>
     *
     * @throws MissingTenantContext
     */
    public function forSale(int|string $saleId): array;

    /**
     * @return list<SaleReturnData>
     *
     * @throws MissingTenantContext
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array;
}
