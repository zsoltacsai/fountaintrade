<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface PurchaseReportSource
{
    /**
     * @return list<PurchaseReceiptSummary>
     *
     * @throws MissingTenantContext
     */
    public function receiptsBetween(CarbonImmutable $from, CarbonImmutable $to): array;
}
