<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use RuntimeException;

final class TaxAuditDocumentUnbuildable extends RuntimeException
{
    /**
     * @param  list<string>  $problems
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('The document cannot be expressed as tax audit data: '.implode(', ', $problems));
    }
}
