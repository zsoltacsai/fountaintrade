<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Exceptions;

use RuntimeException;

final class CustomerChangedMeanwhile extends RuntimeException
{
    public function __construct(public readonly int $customerId)
    {
        parent::__construct('customer_changed_meanwhile');
    }
}
