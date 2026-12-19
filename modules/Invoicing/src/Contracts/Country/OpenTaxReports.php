<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

interface OpenTaxReports
{
    public function countForTenant(int $tenantId): int;
}
