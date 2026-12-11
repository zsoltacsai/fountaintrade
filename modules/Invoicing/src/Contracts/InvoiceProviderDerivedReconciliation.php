<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

interface InvoiceProviderDerivedReconciliation
{
    public function reconcileDerived(
        InvoiceData $invoice,
        InvoiceData $original,
        InvoiceProviderCredentials $credentials,
        string $operationKey,
    ): InvoiceProviderResult;
}
