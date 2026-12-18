<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Deadlines;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\InvoicingOwn\Models\OwnInvoicingSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class IssuanceBlock
{
    public const string REASON = 'reporting_overdue';

    public function __construct(private TenantContext $tenants, private AuditLog $audit) {}

    public function active(): bool
    {
        $tenantId = $this->tenants->currentTenantId();

        if ($tenantId === null) {
            return false;
        }

        return OwnInvoicingSetting::query()
            ->where('tenant_id', (int) $tenantId)
            ->whereNotNull('issuance_blocked_at')
            ->exists();
    }

    public function sync(int $tenantId, bool $shouldBlock, CarbonImmutable $now, int $overdueReports): ?string
    {
        return DB::transaction(function () use ($tenantId, $shouldBlock, $now, $overdueReports): ?string {
            $setting = OwnInvoicingSetting::query()->where('tenant_id', $tenantId)->lockForUpdate()->first();

            if ($setting === null) {
                return null;
            }

            if ($shouldBlock && $setting->issuance_blocked_at === null) {
                $setting->forceFill(['issuance_blocked_at' => $now, 'issuance_block_reason' => self::REASON])->save();
                $this->record('invoicing-own.issuance.blocked', $tenantId, $now, ['overdue_reports' => $overdueReports]);
                Log::error('invoicing-own.issuance.blocked', ['tenant_id' => $tenantId, 'overdue_reports' => $overdueReports]);

                return 'blocked';
            }

            if (! $shouldBlock && $setting->issuance_blocked_at !== null) {
                $blockedSince = $setting->issuance_blocked_at;
                $setting->forceFill(['issuance_blocked_at' => null, 'issuance_block_reason' => null])->save();
                $this->record('invoicing-own.issuance.unblocked', $tenantId, $now, ['blocked_since' => $blockedSince->toIso8601String()]);
                Log::notice('invoicing-own.issuance.unblocked', ['tenant_id' => $tenantId]);

                return 'released';
            }

            return null;
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, int $tenantId, CarbonImmutable $now, array $context): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $tenantId,
            subjectType: 'tenant',
            subjectId: $tenantId,
            context: $context,
            occurredAt: $now,
        ));
    }
}
