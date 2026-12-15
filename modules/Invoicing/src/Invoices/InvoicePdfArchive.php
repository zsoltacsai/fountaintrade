<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final readonly class InvoicePdfArchive
{
    public function __construct(
        private TenantContext $tenantContext,
        private InvoicePdfLocation $location,
    ) {}

    public function store(Invoice $invoice, string $contents, bool $pendingIssue = false): string
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null) {
            throw MissingTenantContext::forModel(Invoice::class);
        }

        if ((int) $tenantId !== $invoice->tenant_id) {
            throw MissingTenantContext::mismatchedTenant(Invoice::class, (string) $tenantId, (string) $invoice->tenant_id);
        }

        if (! str_starts_with($contents, '%PDF-') || strlen($contents) > 25_000_000) {
            throw InvalidInvoice::invalidPdf();
        }

        return DB::transaction(function () use ($invoice, $contents, $pendingIssue): string {
            $current = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($current->status !== InvoiceStatus::Issued && ! ($pendingIssue && $current->status === InvoiceStatus::Uncertain)) {
                throw InvalidInvoice::invalidPdf();
            }

            $hash = hash('sha256', $contents);
            $path = $this->location->pathFor($current, $hash);
            $disk = Storage::disk($this->location->disk());

            if ($current->pdf_deleted_at !== null || ($current->pdf_path !== null && ! in_array($current->pdf_path, [$path, $this->location->legacyPathFor($current, $hash)], true))) {
                throw InvalidInvoice::pdfAlreadyStored();
            }

            $path = $current->pdf_path ?? $path;

            if (! $disk->exists($path)) {
                $written = $disk->put($path, $contents, $this->location->putOptions($current));

                if ($written === false || ! $this->stored($disk, $path)) {
                    throw InvoicePdfWriteFailed::forInvoice($current->id);
                }
            }

            $current->forceFill(['pdf_path' => $path, 'pdf_sha256' => $hash])->save();

            return $path;
        }, attempts: 3);
    }

    public function contents(Invoice $invoice): ?string
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null) {
            throw MissingTenantContext::forModel(Invoice::class);
        }

        if ((int) $tenantId !== $invoice->tenant_id) {
            throw MissingTenantContext::mismatchedTenant(Invoice::class, (string) $tenantId, (string) $invoice->tenant_id);
        }

        $path = $invoice->pdf_path;

        if ($invoice->pdf_deleted_at !== null || $path === null || ! $this->location->owns($invoice, $path)) {
            return null;
        }

        $disk = Storage::disk($this->location->disk());

        return $disk->exists($path) ? $disk->get($path) : null;
    }

    private function stored(Filesystem $disk, string $path): bool
    {
        return $disk->exists($path);
    }
}
