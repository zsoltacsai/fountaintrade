<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

use FountainTrade\InvoicingOwn\Models\OwnDocument;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

final readonly class OwnPdfStaging
{
    public function path(OwnDocument $document, string $rendererName, string $rendererVersion): string
    {
        return sprintf(
            'own-pdf-staging/%d/%d-%s.pdf',
            $document->tenant_id,
            $document->id,
            substr(hash('sha256', $rendererName.'@'.$rendererVersion), 0, 12),
        );
    }

    public function read(OwnDocument $document, string $rendererName, string $rendererVersion): ?string
    {
        $path = $this->path($document, $rendererName, $rendererVersion);
        $disk = $this->disk();

        if (! $disk->exists($path)) {
            return null;
        }

        $bytes = $disk->get($path);

        if (! is_string($bytes) || ! str_starts_with($bytes, '%PDF-') || ! str_contains(substr($bytes, -1024), '%%EOF')) {
            Log::critical('invoicing-own.pdf.staged_invalid', ['document_id' => $document->id, 'tenant_id' => $document->tenant_id]);

            throw PdfRenderFailed::because('staged_pdf_invalid');
        }

        return $bytes;
    }

    public function write(OwnDocument $document, string $rendererName, string $rendererVersion, string $bytes): void
    {
        $path = $this->path($document, $rendererName, $rendererVersion);

        try {
            $written = $this->disk()->put($path, $bytes, ['visibility' => 'private', 'ContentType' => 'application/pdf']);
        } catch (Throwable $failure) {
            throw PdfRenderFailed::because('staging_failed', $failure);
        }

        if ($written === false) {
            throw PdfRenderFailed::because('staging_failed');
        }
    }

    public function discard(OwnDocument $document, string $rendererName, string $rendererVersion): void
    {
        try {
            $this->disk()->delete($this->path($document, $rendererName, $rendererVersion));
        } catch (Throwable $failure) {
            Log::warning('invoicing-own.pdf.staging_discard_failed', ['document_id' => $document->id, 'tenant_id' => $document->tenant_id, 'exception' => $failure::class]);
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('invoicing-own.pdf.staging_disk'));
    }
}
