<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoicePdfStore;
use FountainTrade\Invoicing\Contracts\StoredPdf;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Support\Facades\DB;

final readonly class ArchivedInvoicePdfStore implements InvoicePdfStore
{
    public function __construct(private InvoicePdfArchive $archive) {}

    public function store(int $invoiceId, string $bytes): StoredPdf
    {
        return DB::transaction(function () use ($invoiceId, $bytes): StoredPdf {
            $invoice = $this->invoice($invoiceId, true);
            $this->archive->store($invoice, $bytes, true);
            $stored = $this->invoice($invoiceId, true);

            return new StoredPdf($stored->id, (string) $stored->pdf_sha256, strlen($bytes));
        }, attempts: 3);
    }

    public function contents(int $invoiceId): ?string
    {
        return $this->archive->contents($this->invoice($invoiceId));
    }

    private function invoice(int $invoiceId, bool $lock = false): Invoice
    {
        $query = Invoice::query();

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->find($invoiceId) ?? throw InvalidInvoice::unknownInvoice();
    }
}
