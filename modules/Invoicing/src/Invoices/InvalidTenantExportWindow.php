<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use RuntimeException;

final class InvalidTenantExportWindow extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The tenant invoice export window setting is invalid.');
    }
}
