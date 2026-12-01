<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface PurchaseReceiptDirectory
{
    /**
     * @throws MissingTenantContext
     */
    public function find(int|string $id): ?PurchaseReceiptData;

    /**
     * @return list<PurchaseReceiptData>
     *
     * @throws MissingTenantContext
     */
    public function recent(int $limit = 20): array;

    /**
     * @return list<PurchaseReceiptData>
     *
     * @throws MissingTenantContext
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array;
}
