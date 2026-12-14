<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface InvoiceProviderVolume
{
    /**
     * @throws MissingTenantContext
     */
    public function issuedCount(string $providerCode, CarbonImmutable $from, CarbonImmutable $to): int;
}
