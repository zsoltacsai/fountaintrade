<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Delivery;

use FountainTrade\Invoicing\Models\InvoiceDelivery;

final readonly class DeliveryDispatch
{
    /**
     * @param  list<InvoiceDelivery>  $deliveries
     */
    public function __construct(public array $deliveries, public bool $overQuota) {}
}
