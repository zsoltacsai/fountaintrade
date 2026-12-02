<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

interface InvoiceProviderPreflight
{
    public function isLocallyReady(
        InvoiceData $invoice,
        InvoiceOperation $operation,
        ?InvoiceData $original,
        InvoiceProviderCredentials $credentials,
    ): bool;
}
