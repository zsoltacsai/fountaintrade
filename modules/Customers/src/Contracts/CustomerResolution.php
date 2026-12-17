<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Contracts;

final readonly class CustomerResolution
{
    public function __construct(public CustomerData $customer, public bool $created) {}
}
