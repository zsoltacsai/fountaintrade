<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

final readonly class TenantInvoiceExport
{
    public const string ACTION = 'invoicing.tenant_pdfs.exported';

    private const array MANIFEST_HEADER = ['file', 'invoice_number', 'invoice_date', 'currency_code', 'gross_total', 'pdf_sha256'];

    public function __construct(
        private ConfigRepository $config,
        private InvoicePdfLocation $location,
        private AuditLog $audit,
        private ErasedTenantExportWindow $window,
    ) {}

    /**
     * @return array{path: string, included: int, skipped: int}
     *
     * @throws TenantExportRefused
     */
    public function build(int $tenantId, CarbonImmutable $now): array
    {
        $refusal = $this->window->refusal($tenantId, $now);

        if ($refusal !== null) {
            throw new TenantExportRefused($refusal);
        }

        $temporaryFiles = [];
        $included = 0;
        $skipped = 0;

        try {
            $archivePath = $this->temporaryFile($temporaryFiles);
            $manifestPath = $this->temporaryFile($temporaryFiles);
            $manifest = fopen($manifestPath, 'wb');

            if ($manifest === false) {
                throw new RuntimeException('The manifest could not be created.');
            }

            fputcsv($manifest, self::MANIFEST_HEADER, ',', '"', '');
            $zip = new ZipArchive;

            if ($zip->open($archivePath, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The export archive could not be opened.');
            }

            Invoice::withoutTenantScope()
                ->where('tenant_id', $tenantId)
                ->where('status', InvoiceStatus::Issued->value)
                ->whereNotNull('pdf_path')
                ->whereNull('pdf_deleted_at')
                ->orderBy('id')
                ->each(function (Invoice $invoice) use ($zip, $manifest, &$temporaryFiles, &$included, &$skipped): void {
                    $copy = $this->verifiedCopy($invoice, $temporaryFiles);

                    if ($copy === null) {
                        $skipped++;

                        return;
                    }

                    $file = sprintf('invoice-%d.pdf', $invoice->id);
                    $zip->addFile($copy['path'], $file);
                    fputcsv($manifest, [$file, $this->safeCell((string) $invoice->invoice_number), (string) $invoice->invoice_date?->toDateString(), $invoice->currency_code, (string) $invoice->gross_total, $copy['hash']], ',', '"', '');
                    $included++;
                });

            fclose($manifest);

            if ($included === 0) {
                $zip->close();

                return ['path' => '', 'included' => 0, 'skipped' => $skipped];
            }

            $zip->addFile($manifestPath, 'manifest.csv');
            $zip->close();

            $path = sprintf('%s/invoice-pdfs-%s.zip', $this->directory($tenantId), $now->format('Ymd-His'));
            $stream = fopen($archivePath, 'rb');

            if ($stream === false) {
                throw new RuntimeException('The export archive could not be read.');
            }

            try {
                if (Storage::disk($this->disk())->writeStream($path, $stream, ['visibility' => 'private']) !== true) {
                    throw new RuntimeException('The export archive could not be written to the storage disk.');
                }
            } finally {
                fclose($stream);
            }

            $this->audit->record(new AuditEntry(
                action: self::ACTION,
                tenantId: $tenantId,
                actorType: 'system',
                subjectType: 'tenant',
                subjectId: $tenantId,
                context: ['included' => $included, 'skipped' => $skipped, 'path' => $path],
            ));

            return ['path' => $path, 'included' => $included, 'skipped' => $skipped];
        } finally {
            foreach ($temporaryFiles as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    public function deleteAll(int $tenantId): void
    {
        $disk = Storage::disk($this->disk());

        foreach ($disk->files($this->directory($tenantId)) as $file) {
            if (str_starts_with(basename($file), 'invoice-pdfs-')) {
                $disk->delete($file);
            }
        }
    }

    public function disk(): string
    {
        $disk = $this->config->get('core_privacy.export_disk');

        return is_string($disk) && $disk !== '' ? $disk : (string) $this->config->get('filesystems.default', 'local');
    }

    private function directory(int $tenantId): string
    {
        return 'tenant-exports/'.$tenantId;
    }

    /**
     * @param  list<string>  $temporaryFiles
     * @return array{path: string, hash: string}|null
     */
    private function verifiedCopy(Invoice $invoice, array &$temporaryFiles): ?array
    {
        $path = (string) $invoice->pdf_path;

        if (! $this->location->owns($invoice, $path)) {
            return null;
        }

        try {
            $source = Storage::disk($this->location->disk())->readStream($path);
        } catch (Throwable $error) {
            report($error);

            return null;
        }

        if (! is_resource($source)) {
            return null;
        }

        $target = $this->temporaryFile($temporaryFiles);

        try {
            $copy = fopen($target, 'wb');

            if ($copy === false) {
                return null;
            }

            $context = hash_init('sha256');
            $size = 0;

            while (! feof($source)) {
                $chunk = fread($source, 1_048_576);

                if ($chunk === false) {
                    fclose($copy);

                    return null;
                }

                $size += strlen($chunk);
                hash_update($context, $chunk);
                fwrite($copy, $chunk);
            }

            fclose($copy);
        } finally {
            fclose($source);
        }

        $hash = hash_final($context);

        if ($size === 0 || ($invoice->pdf_sha256 !== null && ! hash_equals(strtolower($invoice->pdf_sha256), $hash))) {
            return null;
        }

        return ['path' => $target, 'hash' => $hash];
    }

    /**
     * @param  list<string>  $temporaryFiles
     */
    private function temporaryFile(array &$temporaryFiles): string
    {
        $file = tempnam(sys_get_temp_dir(), 'ft-invoice-export-');

        if ($file === false) {
            throw new RuntimeException('A temporary export file could not be created.');
        }

        $temporaryFiles[] = $file;

        return $file;
    }

    private function safeCell(string $value): string
    {
        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }
}
