<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Jobs;

use FountainTrade\Core\Contracts\Queue\QueueName;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class ArchiveInvoicePdf implements ShouldBeUnique, ShouldQueue, TenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 3600;

    /** @var list<int> */
    public array $backoff = [15, 60, 180, 600];

    public function __construct(
        public readonly int $tenantId,
        public readonly int $invoiceId,
    ) {
        $this->onQueue(QueueName::Invoicing->value);
    }

    public function tenantId(): int
    {
        return $this->tenantId;
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->invoiceId;
    }

    public function failed(Throwable $exception): void
    {
        Log::error('invoicing.pdf_archive_failed', [
            'tenant_id' => $this->tenantId,
            'invoice_id' => $this->invoiceId,
            'failure' => $exception::class,
        ]);
    }

    public function handle(
        InvoiceProviderRegistry $providers,
        InvoiceProviderSettingsDirectory $providerSettings,
        InvoicePdfArchive $archive,
    ): void {
        $invoice = Invoice::query()->findOrFail($this->invoiceId);

        if ($invoice->tenant_id !== $this->tenantId) {
            throw new RuntimeException('Invoice tenant context mismatch.');
        }

        if ($invoice->status !== InvoiceStatus::Issued || $invoice->pdf_path !== null || $invoice->provider_code === null || $invoice->provider_invoice_id === null) {
            return;
        }

        $provider = $providers->find($invoice->provider_code);
        $credentials = $providerSettings->credentialsFor($invoice->provider_code);

        if ($provider === null || $credentials === null) {
            throw new RuntimeException('Invoice PDF provider configuration is unavailable.');
        }

        $contents = $provider->fetchPdf($invoice->provider_invoice_id, $credentials);

        if ($contents === null) {
            throw new RuntimeException('Invoice PDF is not available yet.');
        }

        $archive->store($invoice, $contents);
    }
}
