<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

final readonly class ExpiredInvoicePdfPruner
{
    public const string ACTION = 'invoicing.invoice.pdf_pruned';

    public const string HASH_UNAVAILABLE = 'hash_unavailable';

    public const string HASH_MISMATCH = 'hash_mismatch';

    public const string DELETE_FAILED = 'delete_failed';

    public const string UNEXPECTED_PATH = 'unexpected_path';

    private const int CHUNK = 200;

    public function __construct(
        private PlatformInvoiceRetention $retention,
        private AuditLog $audit,
    ) {}

    /**
     * @return array{expired: int, pruned: int, failed: int, reasons: array<string, int>, refused: ?string}
     */
    public function prune(CarbonImmutable $now, bool $dryRun = false): array
    {
        $problem = $this->retention->problem();

        if ($problem !== null) {
            Log::error('invoicing.pdf_prune.refused', ['reason' => $problem]);

            return ['expired' => 0, 'pruned' => 0, 'failed' => 0, 'reasons' => [], 'refused' => $problem];
        }

        $tenantId = $this->retention->platformTenantId();

        if ($tenantId === null) {
            return ['expired' => 0, 'pruned' => 0, 'failed' => 0, 'reasons' => [], 'refused' => null];
        }

        $cutoff = $this->retention->expiredBefore($now);

        if ($dryRun) {
            return ['expired' => $this->expired($tenantId, $cutoff)->count(), 'pruned' => 0, 'failed' => 0, 'reasons' => [], 'refused' => null];
        }

        $pruned = 0;
        $failed = [];
        $reasons = [];

        do {
            $invoices = $this->expired($tenantId, $cutoff)->whereNotIn('id', $failed)->orderBy('id')->limit(self::CHUNK)->get();

            foreach ($invoices as $invoice) {
                $reason = $this->pruneOne($invoice, $now);

                if ($reason === null) {
                    $pruned++;

                    continue;
                }

                $failed[] = $invoice->id;
                $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                Log::warning('invoicing.pdf_prune.skipped', ['invoice_id' => $invoice->id, 'tenant_id' => $invoice->tenant_id, 'reason' => $reason]);
            }
        } while ($invoices->count() === self::CHUNK);

        return ['expired' => $pruned + count($failed), 'pruned' => $pruned, 'failed' => count($failed), 'reasons' => $reasons, 'refused' => null];
    }

    /**
     * @return Builder<Invoice>
     */
    private function expired(int $tenantId, CarbonImmutable $cutoff): Builder
    {
        return Invoice::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->where('status', InvoiceStatus::Issued->value)
            ->whereNotNull('pdf_path')
            ->whereNull('pdf_deleted_at')
            ->whereNull('legal_hold_at')
            ->whereRaw('COALESCE(invoice_date, DATE(created_at)) < ?', [$cutoff->toDateString()]);
    }

    private function pruneOne(Invoice $invoice, CarbonImmutable $now): ?string
    {
        $path = (string) $invoice->pdf_path;

        if (! str_starts_with($path, sprintf('tenants/%d/invoices/%d/', $invoice->tenant_id, $invoice->id))) {
            return self::UNEXPECTED_PATH;
        }

        $failure = self::HASH_UNAVAILABLE;

        try {
            $disk = Storage::disk('s3');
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
                action: self::ACTION,
                tenantId: $invoice->tenant_id,
                actorType: 'system',
                subjectType: 'invoicing_invoice',
                subjectId: $invoice->id,
                context: [
                    'pdf_sha256' => $hash,
                    'retention_years' => $this->retention->years(),
                    'invoice_date' => $invoice->invoice_date?->toDateString(),
                ],
            ));
        } catch (Throwable $error) {
            report($error);

            return $failure;
        }

        return null;
    }
}
