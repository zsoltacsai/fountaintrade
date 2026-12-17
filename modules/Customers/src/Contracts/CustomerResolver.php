<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Contracts;

interface CustomerResolver
{
    /**
     * @throws ExternalCustomerRejected
     */
    public function findOrCreate(ExternalCustomer $customer): CustomerResolution;
}
