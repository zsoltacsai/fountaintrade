<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface InvoiceDirectory
{
    /**
     * @throws MissingTenantContext
     */
    public function find(int|string $id): ?InvoiceData;

    /**
     * @return list<InvoiceData>
     *
     * @throws MissingTenantContext
     */
    public function recent(int $limit = 20): array;

    /**
     * @return list<InvoiceData>
     *
     * @throws MissingTenantContext
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array;
}
