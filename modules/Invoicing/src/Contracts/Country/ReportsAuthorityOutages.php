<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Carbon\CarbonImmutable;

interface ReportsAuthorityOutages
{
    /**
     * @return list<AuthorityOutage>
     */
    public function outagesSince(int $tenantId, CarbonImmutable $since): array;
}
