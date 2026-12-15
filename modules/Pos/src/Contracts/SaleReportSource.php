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

    /**
     * Completed sales with a completion instant in [$startsAt, $endsAt), in the order they completed.
     *
     * @return iterable<SaleCompletion>
     *
     * @throws MissingTenantContext
     */
    public function completionsBetween(CarbonImmutable $startsAt, CarbonImmutable $endsAt): iterable;
}
