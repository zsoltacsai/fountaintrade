<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Quota;

use RuntimeException;

final class OwnInvoiceQuotaExceeded extends RuntimeException
{
    public function __construct(public readonly int $limit, public readonly int $used)
    {
        parent::__construct('The monthly own invoice hard limit is exceeded.');
    }
}
