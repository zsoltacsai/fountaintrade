<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use RuntimeException;

final class InvalidPlatformRetention extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('The platform invoice retention settings are invalid: '.$reason.'.');
    }
}
