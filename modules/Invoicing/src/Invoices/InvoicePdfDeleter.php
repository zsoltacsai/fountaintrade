<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Support\Facades\Storage;
use Throwable;

final readonly class InvoicePdfDeleter
{
    public const string HASH_UNAVAILABLE = 'hash_unavailable';

    public const string HASH_MISMATCH = 'hash_mismatch';

    public const string DELETE_FAILED = 'delete_failed';

    public const string UNEXPECTED_PATH = 'unexpected_path';

    public function __construct(
        private InvoicePdfLocation $location,
        private AuditLog $audit,
    ) {}

    /**
     * @param  array<string, scalar|null>  $context
     */
    public function delete(Invoice $invoice, CarbonImmutable $now, string $action, array $context): ?string
    {
        $path = (string) $invoice->pdf_path;

        if (! $this->location->owns($invoice, $path)) {
            return self::UNEXPECTED_PATH;
        }

        $failure = self::HASH_UNAVAILABLE;

        try {
            $disk = Storage::disk($this->location->disk());
            $contents = $disk->get($path);

            if (! is_string($contents) || $contents === '') {
                return self::HASH_UNAVAILABLE;
            }

            $hash = hash('sha256', $contents);

            if ($invoice->pdf_sha256 !== null && ! hash_equals(strtolower($invoice->pdf_sha256), $hash)) {
                return self::HASH_MISMATCH;
            }

            if ($invoice->pdf_sha256 === null) {
                Invoice::withoutTenantScope()->whereKey($invoice->id)->update(['pdf_sha256' => $hash]);
            }

            $failure = self::DELETE_FAILED;
            $disk->delete($path);

            if ($disk->exists($path)) {
                return self::DELETE_FAILED;
            }

            Invoice::withoutTenantScope()->whereKey($invoice->id)->update(['pdf_deleted_at' => $now->toDateTimeString()]);
            $this->audit->record(new AuditEntry(
                action: $action,
                tenantId: $invoice->tenant_id,
                actorType: 'system',
                subjectType: 'invoicing_invoice',
                subjectId: $invoice->id,
                context: ['pdf_sha256' => $hash, ...$context],
            ));
        } catch (Throwable $error) {
            report($error);

            return $failure;
        }

        return null;
    }
}
