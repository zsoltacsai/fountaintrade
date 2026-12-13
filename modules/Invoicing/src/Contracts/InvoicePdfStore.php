<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

interface InvoicePdfStore
{
    public function store(int $invoiceId, string $bytes): StoredPdf;

    public function contents(int $invoiceId): ?string;
}
