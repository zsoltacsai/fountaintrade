<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Invoices;

final class ManualInvoiceIssuer implements PlatformInvoiceIssuer
{
    public function request(InvoiceRequest $request): InvoiceIssuance
    {
        return InvoiceIssuance::manual();
    }

    public function pdf(string $invoicingInvoiceId): ?string
    {
        return null;
    }
}
