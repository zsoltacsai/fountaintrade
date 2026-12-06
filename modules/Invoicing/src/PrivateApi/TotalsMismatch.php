<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use RuntimeException;

final class TotalsMismatch extends RuntimeException
{
    public function __construct(public readonly int $net, public readonly int $vat, public readonly int $gross)
    {
        parent::__construct('totals_mismatch');
    }
}
