<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

final readonly class ExpiredTenantInvoicePdfPruner
{
    public const string ACTION = 'invoicing.invoice.pdf_pruned';

    public const string REASON = 'tenant_export_window_elapsed';

    private const int CHUNK = 200;

    public function __construct(
        private TenantInvoiceRetention $retention,
        private PlatformInvoiceRetention $platform,
        private ErasedTenantExportWindow $window,
        private InvoicePdfDeleter $deleter,
        private TenantInvoiceExport $export,
    ) {}

    /**
     * @return array{tenants: int, expired: int, pruned: int, failed: int, reasons: array<string, int>, refused: ?string}
     */
    public function prune(CarbonImmutable $now, bool $dryRun = false): array
    {
        $problem = $this->window->problem();

        if ($problem !== null) {
            Log::error('invoicing.tenant_pdf_prune.refused', ['reason' => $problem]);

            return $this->result(0, 0, 0, 0, [], $problem);
        }

        $days = $this->retention->exportWindowDays();
        $tenants = 0;
        $expired = 0;
        $pruned = 0;
        $failed = 0;
        $reasons = [];

        foreach ($this->tenantIds() as $tenantId) {
            $completedAt = $this->platform->isPlatformTenant($tenantId) ? null : $this->window->completedAt($tenantId);

            if ($completedAt === null || $completedAt->addDays($days)->greaterThan($now)) {
                continue;
            }

            $tenants++;

            if ($dryRun) {
                $expired += $this->expired($tenantId)->count();

                continue;
            }

            $skipped = [];

            do {
                $invoices = $this->expired($tenantId)->whereNotIn('id', $skipped)->orderBy('id')->limit(self::CHUNK)->get();

                foreach ($invoices as $invoice) {
                    $reason = $this->deleter->delete($invoice, $now, self::ACTION, [
                        'reason' => self::REASON,
                        'export_window_days' => $days,
                        'deletion_completed_at' => $completedAt->toDateString(),
                    ]);

                    if ($reason === null) {
                        $pruned++;
                        $expired++;

                        continue;
                    }

                    $skipped[] = $invoice->id;
                    $failed++;
                    $expired++;
                    $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                    Log::warning('invoicing.tenant_pdf_prune.skipped', ['invoice_id' => $invoice->id, 'tenant_id' => $invoice->tenant_id, 'reason' => $reason]);
                }
            } while ($invoices->count() === self::CHUNK);

            $this->export->deleteAll($tenantId);
        }

        return $this->result($tenants, $expired, $pruned, $failed, $reasons, null);
    }

    /**
     * @return list<int>
     */
    private function tenantIds(): array
    {
        return array_values(array_map(intval(...), Invoice::withoutTenantScope()
            ->whereNotNull('pdf_path')
            ->whereNull('pdf_deleted_at')
            ->whereNull('legal_hold_at')
            ->where('status', InvoiceStatus::Issued->value)
            ->distinct()
            ->orderBy('tenant_id')
            ->pluck('tenant_id')
            ->all()));
    }

    /**
     * @return Builder<Invoice>
     */
    private function expired(int $tenantId): Builder
    {
        return Invoice::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->where('status', InvoiceStatus::Issued->value)
            ->whereNotNull('pdf_path')
            ->whereNull('pdf_deleted_at')
            ->whereNull('legal_hold_at');
    }

    /**
     * @param  array<string, int>  $reasons
     * @return array{tenants: int, expired: int, pruned: int, failed: int, reasons: array<string, int>, refused: ?string}
     */
    private function result(int $tenants, int $expired, int $pruned, int $failed, array $reasons, ?string $refused): array
    {
        return ['tenants' => $tenants, 'expired' => $expired, 'pruned' => $pruned, 'failed' => $failed, 'reasons' => $reasons, 'refused' => $refused];
    }
}
