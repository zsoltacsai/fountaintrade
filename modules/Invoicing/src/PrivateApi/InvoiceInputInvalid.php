<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use RuntimeException;

final class InvoiceInputInvalid extends RuntimeException
{
    /**
     * @param  array<string, string>  $details
     */
    public function __construct(public readonly string $errorCode, public readonly array $details)
    {
        parent::__construct($errorCode);
    }
}
