<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Invoices;

interface PlatformInvoiceIssuer
{
    public function request(InvoiceRequest $request): InvoiceIssuance;

    public function pdf(string $invoicingInvoiceId): ?string;
}
