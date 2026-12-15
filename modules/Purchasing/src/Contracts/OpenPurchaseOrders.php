<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Contracts;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface OpenPurchaseOrders
{
    /**
     * Orders placed with the supplier whose goods have not been fully received yet.
     *
     * @throws MissingTenantContext
     */
    public function count(): int;
}
