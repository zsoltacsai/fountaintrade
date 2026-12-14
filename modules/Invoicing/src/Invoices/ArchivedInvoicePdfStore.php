<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoicePdfStore;
use FountainTrade\Invoicing\Contracts\StoredPdf;
use FountainTrade\Invoicing\Models\Invoice;

final readonly class ArchivedInvoicePdfStore implements InvoicePdfStore
{
    public function __construct(private InvoicePdfArchive $archive) {}

    public function store(int $invoiceId, string $bytes): StoredPdf
    {
        $invoice = $this->invoice($invoiceId);
        $this->archive->store($invoice, $bytes, true);
        $stored = $this->invoice($invoiceId);

        return new StoredPdf($stored->id, (string) $stored->pdf_sha256, strlen($bytes));
    }

    public function contents(int $invoiceId): ?string
    {
        return $this->archive->contents($this->invoice($invoiceId));
    }

    private function invoice(int $invoiceId): Invoice
    {
        return Invoice::query()->find($invoiceId) ?? throw InvalidInvoice::unknownInvoice();
    }
}
