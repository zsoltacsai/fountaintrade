<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Exceptions;

use RuntimeException;

final class TaxNumberAlreadyUsed extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('tax_number_already_used');
    }
}
