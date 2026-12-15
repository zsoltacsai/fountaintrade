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
    public function dailyTotals(CarbonImmutable $from, CarbonImmutable $to, int $utcOffsetSeconds): array;

    /**
     * @return iterable<SaleProductTotals>
     *
     * @throws MissingTenantContext
     */
    public function productTotals(CarbonImmutable $from, CarbonImmutable $to): iterable;

    /**
     * Completed sales summed per window and currency; each window is [startsAt, endsAt) and may overlap the others.
     * Only windows and currencies that have at least one sale are returned; $window is the index in $windows.
     *
     * @param  list<SaleWindow>  $windows
     * @return list<SaleWindowTotals>
     *
     * @throws MissingTenantContext
     */
    public function windowTotals(array $windows): array;
}
