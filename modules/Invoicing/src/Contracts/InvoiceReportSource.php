<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface InvoiceReportSource
{
    /**
     * @return list<InvoiceTotals>
     *
     * @throws MissingTenantContext
     */
    public function totalsBetween(CarbonImmutable $from, CarbonImmutable $to): array;
}
