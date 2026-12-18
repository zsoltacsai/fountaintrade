<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Deadlines;

use RuntimeException;

final class InvalidDeadlineThresholds extends RuntimeException
{
    public function __construct(public readonly string $key)
    {
        parent::__construct('The invoicing-own.deadlines configuration is invalid: '.$key.'.');
    }
}
