<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

final readonly class ExpiredInvoicePdfPruner
{
    public const string ACTION = 'invoicing.invoice.pdf_pruned';

    private const int CHUNK = 200;

    public function __construct(
        private PlatformInvoiceRetention $retention,
        private InvoicePdfDeleter $deleter,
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
                $reason = $this->deleter->delete($invoice, $now, self::ACTION, [
                    'retention_years' => $this->retention->years(),
                    'invoice_date' => $invoice->invoice_date?->toDateString(),
                ]);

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
}
