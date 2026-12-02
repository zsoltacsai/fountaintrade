<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Client;

use RuntimeException;

final class BillingoApiException extends RuntimeException
{
    public function __construct(public readonly ?int $httpStatus)
    {
        parent::__construct($httpStatus === null ? 'Billingo API request failed.' : 'Billingo API returned an unsuccessful response.');
    }
}
