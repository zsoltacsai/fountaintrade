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
            'own-pdf-staging/%d/%d-%s.stage',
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

        $staged = $disk->get($path);

        if ($staged === null) {
            throw PdfRenderFailed::because('staging_read_failed');
        }

        $bytes = substr($staged, 32);

        if (! str_starts_with($bytes, '%PDF-') || ! str_contains(substr($bytes, -1024), '%%EOF')
            || ! hash_equals($this->checksum($document, $bytes), substr($staged, 0, 32))) {
            Log::critical('invoicing-own.pdf.staged_invalid', ['document_id' => $document->id, 'tenant_id' => $document->tenant_id]);
            $this->discard($document, $rendererName, $rendererVersion);

            return null;
        }

        return $bytes;
    }

    public function write(OwnDocument $document, string $rendererName, string $rendererVersion, string $bytes): void
    {
        $path = $this->path($document, $rendererName, $rendererVersion);

        try {
            $written = $this->disk()->put($path, $this->checksum($document, $bytes).$bytes, ['visibility' => 'private', 'ContentType' => 'application/octet-stream']);
        } catch (Throwable $failure) {
            throw PdfRenderFailed::because('staging_failed', $failure);
        }

        if ($written === false) {
            throw PdfRenderFailed::because('staging_failed');
        }

        $readBack = $this->read($document, $rendererName, $rendererVersion);

        if ($readBack !== $bytes) {
            Log::critical('invoicing-own.pdf.staging_digest_mismatch', ['document_id' => $document->id, 'tenant_id' => $document->tenant_id]);

            if ($readBack !== null) {
                $this->discard($document, $rendererName, $rendererVersion);
            }

            throw PdfRenderFailed::because('staging_digest_mismatch');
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

    private function checksum(OwnDocument $document, string $bytes): string
    {
        return hash('sha256', $document->payload_sha256.$bytes, true);
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('invoicing-own.pdf.staging_disk'));
    }
}
