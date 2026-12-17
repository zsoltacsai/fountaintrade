<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Reporting;

use RuntimeException;

final class NavOutcomeUncertain extends RuntimeException
{
    public function __construct(public readonly string $reasonCode)
    {
        parent::__construct('The outcome of the NAV request is not known: '.$reasonCode);
    }
}
