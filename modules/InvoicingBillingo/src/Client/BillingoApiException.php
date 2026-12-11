<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Client;

use RuntimeException;

final class BillingoApiException extends RuntimeException
{
    public const string DUPLICATE_VENDOR_ID = 'duplicate_vendor_id';

    public const string CANNOT_CANCEL_DOCUMENT = 'cannot_cancel_document';

    public function __construct(public readonly ?int $httpStatus, public readonly ?string $reason = null)
    {
        parent::__construct($httpStatus === null ? 'Billingo API request failed.' : 'Billingo API returned an unsuccessful response.');
    }
}
