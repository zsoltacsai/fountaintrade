<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Exports;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\Country\TaxAuditDataSource;
use FountainTrade\Invoicing\Contracts\Country\TaxAuditDocumentUnbuildable;
use FountainTrade\Invoicing\Contracts\InvoicePdfStore;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnDocumentFile;
use FountainTrade\InvoicingOwn\Models\OwnExport;
use FountainTrade\InvoicingOwn\Reporting\ReportedDocuments;
use FountainTrade\InvoicingOwn\Reporting\UnreadableDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

final readonly class OwnExportBuilder
{
    private const array MANIFEST_HEADER = ['file', 'document_number', 'type', 'invoice_date', 'currency_code', 'gross_total', 'status', 'sha256'];

    public function __construct(
        private TenantContext $tenants,
        private ReportedDocuments $documents,
        private InvoiceCountryProfileRegistry $profiles,
        private InvoicePdfStore $pdfs,
        private AuditLog $audit,
    ) {}

    public function run(int $exportId): void
    {
        $tenantId = (int) $this->tenants->currentTenantId();
        $claimed = OwnExport::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($exportId)
            ->where('status', OwnExport::QUEUED)
            ->update(['status' => OwnExport::RUNNING, 'started_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        $export = OwnExport::query()->where('tenant_id', $tenantId)->whereKey($exportId)->firstOrFail();
        $directory = (string) config('invoicing-own.exports.work_directory').'/'.Str::uuid()->toString();

        try {
            File::ensureDirectoryExists($directory);
            $this->generate($export, $directory);
        } catch (ExportTooLarge) {
            $this->fail($export, 'too_many_documents');
        } catch (Throwable $failure) {
            Log::error('invoicing-own.export.failed', ['tenant_id' => $tenantId, 'export_id' => $exportId, 'exception' => $failure::class]);
            $this->fail($export, 'generation_failed');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    private function generate(OwnExport $export, string $directory): void
    {
        $query = $this->selection($export);

        if ($query->count() > (int) config('invoicing-own.exports.max_documents')) {
            throw new ExportTooLarge;
        }

        $zipPath = $directory.'/export.zip';
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The export archive cannot be created.');
        }

        $manifestPath = $directory.'/manifest.csv';
        $manifest = fopen($manifestPath, 'wb');

        if ($manifest === false) {
            throw new RuntimeException('The export manifest cannot be created.');
        }

        fputcsv($manifest, self::MANIFEST_HEADER, ',', '"', '');

        $counts = new ExportCounters;
        $includePrivate = $export->include_private_buyer_data ?? config('invoicing-own.exports.include_private_buyer_data') === true;

        $query->chunkById(max(1, (int) config('invoicing-own.exports.chunk_size')), function ($chunk) use ($export, $zip, $manifest, $directory, $includePrivate, $counts): void {
            foreach ($chunk as $document) {
                $counts->position++;
                $row = $export->type === OwnExport::TYPE_TAX_AUDIT
                    ? $this->auditEntry($document, $zip, $directory, $counts->position, $includePrivate)
                    : $this->pdfEntry($document, $zip, $directory, $counts->position);

                if ($row['status'] === 'ok') {
                    $counts->done++;
                } else {
                    $counts->failed++;
                }

                fputcsv($manifest, array_map(CsvCell::safe(...), [$row['file'], $document->document_number, $document->type, $document->invoice_date->toDateString(), $document->currency_code, $document->gross_total, $row['status'], $row['sha256']]), ',', '"', '');
            }
        });

        fclose($manifest);
        $zip->addFile($manifestPath, 'manifest.csv');

        if (! $zip->close()) {
            throw new RuntimeException('The export archive cannot be written.');
        }

        $stream = fopen($zipPath, 'rb');

        if ($stream === false) {
            throw new RuntimeException('The export archive cannot be read.');
        }

        $path = sprintf('tenants/%d/invoicing-own/exports/%d.zip', $export->tenant_id, $export->id);

        try {
            $stored = Storage::disk((string) config('invoicing-own.exports.disk'))->put($path, $stream);
        } finally {
            fclose($stream);
        }

        if ($stored === false) {
            throw new RuntimeException('The export archive cannot be stored.');
        }

        $export->forceFill([
            'status' => OwnExport::READY,
            'document_count' => $counts->done,
            'failed_count' => $counts->failed,
            'file_path' => $path,
            'file_sha256' => (string) hash_file('sha256', $zipPath),
            'file_bytes' => (int) filesize($zipPath),
            'completed_at' => now(),
            'expires_at' => now()->addDays(max(1, (int) config('invoicing-own.exports.retention_days'))),
        ])->save();

        $this->audit->record(new AuditEntry(
            action: 'invoicing-own.export.completed',
            tenantId: $export->tenant_id,
            actorId: $export->requested_by,
            subjectType: 'invoicing_own_exports',
            subjectId: $export->id,
            context: ['type' => $export->type, 'documents' => $counts->done, 'failed' => $counts->failed],
            occurredAt: now()->toImmutable(),
        ));
    }

    /**
     * @return Builder<OwnDocument>
     */
    private function selection(OwnExport $export): Builder
    {
        $query = OwnDocument::query()->where('tenant_id', $export->tenant_id);

        if ($export->range_kind === 'date') {
            return $query->where('invoice_date', '>=', $export->range_from)->where('invoice_date', '<=', $export->range_to);
        }

        $first = OwnDocument::query()->where('tenant_id', $export->tenant_id)->where('series_id', $export->series_id)->where('document_number', $export->range_from)->firstOrFail();
        $last = OwnDocument::query()->where('tenant_id', $export->tenant_id)->where('series_id', $export->series_id)->where('document_number', $export->range_to)->firstOrFail();

        return $query->where('series_id', $export->series_id)->where('sequence_number', '>=', $first->sequence_number)->where('sequence_number', '<=', $last->sequence_number);
    }

    /**
     * @return array{file: string, status: string, sha256: string}
     */
    private function auditEntry(OwnDocument $document, ZipArchive $zip, string $directory, int $index, bool $includePrivate): array
    {
        $name = 'invoices/'.$this->fileName($document).'.xml';
        $source = $this->profiles->find($document->profile_country_code);

        if (! $source instanceof TaxAuditDataSource) {
            return ['file' => '', 'status' => 'audit_not_supported', 'sha256' => ''];
        }

        try {
            $xml = $source->auditXml($this->documents->forAudit($document), $includePrivate);
        } catch (TaxAuditDocumentUnbuildable|UnreadableDocument) {
            return ['file' => '', 'status' => 'unbuildable', 'sha256' => ''];
        }

        $path = $directory.'/'.$index.'.xml';
        file_put_contents($path, $xml);
        $zip->addFile($path, $name);

        return ['file' => $name, 'status' => 'ok', 'sha256' => hash('sha256', $xml)];
    }

    /**
     * @return array{file: string, status: string, sha256: string}
     */
    private function pdfEntry(OwnDocument $document, ZipArchive $zip, string $directory, int $index): array
    {
        $file = OwnDocumentFile::query()->where('tenant_id', $document->tenant_id)->where('document_id', $document->id)->first();
        $bytes = $file === null ? null : $this->pdfs->contents($document->invoice_id);

        if ($file === null || $bytes === null) {
            return ['file' => '', 'status' => 'pdf_missing', 'sha256' => ''];
        }

        if (! hash_equals($file->sha256, hash('sha256', $bytes))) {
            Log::critical('invoicing-own.export.pdf_hash_mismatch', ['tenant_id' => $document->tenant_id, 'document_id' => $document->id]);

            return ['file' => '', 'status' => 'hash_mismatch', 'sha256' => $file->sha256];
        }

        $name = 'pdf/'.$this->fileName($document).'.pdf';
        $path = $directory.'/'.$index.'.pdf';
        file_put_contents($path, $bytes);
        $zip->addFile($path, $name);

        return ['file' => $name, 'status' => 'ok', 'sha256' => $file->sha256];
    }

    private function fileName(OwnDocument $document): string
    {
        return preg_replace('/[^A-Za-z0-9._-]+/', '_', $document->document_number).'-'.$document->id;
    }

    private function fail(OwnExport $export, string $code): void
    {
        $export->forceFill(['status' => OwnExport::FAILED, 'error_code' => $code, 'completed_at' => now()])->save();

        $this->audit->record(new AuditEntry(
            action: 'invoicing-own.export.failed',
            tenantId: $export->tenant_id,
            actorId: $export->requested_by,
            subjectType: 'invoicing_own_exports',
            subjectId: $export->id,
            context: ['type' => $export->type, 'code' => $code],
            occurredAt: now()->toImmutable(),
        ));
    }
}
