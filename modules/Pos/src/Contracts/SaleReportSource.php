<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface SaleReportSource
{
    /**
     * @return list<SaleDailyTotals>
     *
     * @throws MissingTenantContext
     */
    public function dailyTotals(CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * @return iterable<SaleProductTotals>
     *
     * @throws MissingTenantContext
     */
    public function productTotals(CarbonImmutable $from, CarbonImmutable $to): iterable;
}
