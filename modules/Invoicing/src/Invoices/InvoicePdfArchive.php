<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final readonly class InvoicePdfArchive
{
    public function __construct(private TenantContext $tenantContext) {}

    public function store(Invoice $invoice, string $contents): string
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

        return DB::transaction(function () use ($invoice, $contents): string {
            $current = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($current->status !== InvoiceStatus::Issued) {
                throw InvalidInvoice::invalidPdf();
            }

            $path = sprintf(
                'tenants/%d/invoices/%d/%s.pdf',
                $current->tenant_id,
                $current->id,
                hash('sha256', $contents),
            );
            $disk = Storage::disk('s3');

            if ($current->pdf_deleted_at !== null || ($current->pdf_path !== null && $current->pdf_path !== $path)) {
                throw InvalidInvoice::pdfAlreadyStored();
            }

            if (! $disk->exists($path)) {
                $disk->put($path, $contents, [
                    'visibility' => 'private',
                    'ContentType' => 'application/pdf',
                ]);
            }

            $current->forceFill(['pdf_path' => $path, 'pdf_sha256' => hash('sha256', $contents)])->save();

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

        if ($invoice->pdf_deleted_at !== null || $path === null || ! str_starts_with($path, sprintf('tenants/%d/invoices/%d/', $invoice->tenant_id, $invoice->id))) {
            return null;
        }

        $disk = Storage::disk('s3');

        return $disk->exists($path) ? $disk->get($path) : null;
    }
}
