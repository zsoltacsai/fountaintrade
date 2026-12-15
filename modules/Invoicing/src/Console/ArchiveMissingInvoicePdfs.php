<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Console;

use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Jobs\ArchiveInvoicePdf;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Console\Command;

final class ArchiveMissingInvoicePdfs extends Command
{
    public const string NAME = 'ft:invoicing:archive-missing-pdfs';

    public const int GRACE_MINUTES = 15;

    protected $signature = self::NAME.' {--days=7 : Only invoices issued within this many days}';

    protected $description = 'Queue the PDF archiving of issued invoices that still have no stored PDF';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $queued = 0;

        Invoice::withoutTenantScope()
            ->where('status', InvoiceStatus::Issued->value)
            ->whereNull('pdf_path')
            ->whereNull('pdf_deleted_at')
            ->whereNotNull('provider_code')
            ->whereNotNull('provider_invoice_id')
            ->where('issued_at', '<=', now()->subMinutes(self::GRACE_MINUTES))
            ->where('issued_at', '>=', now()->subDays($days))
            ->orderBy('id')
            ->each(function (Invoice $invoice) use (&$queued): void {
                ArchiveInvoicePdf::dispatch($invoice->tenant_id, $invoice->id);
                $queued++;
            });

        $this->info(sprintf('Queued the PDF archiving of %d issued invoices.', $queued));

        return self::SUCCESS;
    }
}
