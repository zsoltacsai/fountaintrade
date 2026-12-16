<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav\Xml;

use RuntimeException;

final class InvoiceDataUnbuildable extends RuntimeException
{
    /**
     * @param  list<string>  $problems
     */
    private function __construct(public readonly array $problems)
    {
        parent::__construct('The document cannot be expressed as NAV invoice data: '.implode(', ', $problems));
    }

    /**
     * @param  list<string>  $problems
     */
    public static function because(array $problems): self
    {
        return new self($problems);
    }
}
