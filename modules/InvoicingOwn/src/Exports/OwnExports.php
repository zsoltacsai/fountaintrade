<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Exports;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\Country\TaxAuditDataSource;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Jobs\GenerateOwnExport;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnExport;
use FountainTrade\InvoicingOwn\Providers\OwnIssuanceGate;
use Illuminate\Support\Facades\DB;

final readonly class OwnExports
{
    public const string TAX_AUDIT_PERMISSION = 'invoicing.tax-reporting.view';

    public const string PDF_BUNDLE_PERMISSION = 'invoicing.invoices.view';

    public function __construct(
        private TenantContext $tenants,
        private TenantPermissions $permissions,
        private OwnInvoicerActivation $activation,
        private OwnIssuanceGate $gate,
        private InvoiceCountryProfileRegistry $profiles,
        private AuditLog $audit,
    ) {}

    public static function permissionFor(string $type): ?string
    {
        return match ($type) {
            OwnExport::TYPE_TAX_AUDIT => self::TAX_AUDIT_PERMISSION,
            OwnExport::TYPE_PDF_BUNDLE => self::PDF_BUNDLE_PERMISSION,
            default => null,
        };
    }

    /**
     * @throws ExportRefused
     */
    public function request(User $actor, string $type, string $rangeKind, string $from, string $to, ?string $ip, ?string $userAgent, ?bool $includePrivateBuyerData = null): OwnExport
    {
        $tenantId = $this->assertMayUse($actor, $type);
        $range = $this->resolveRange($tenantId, $rangeKind, trim($from), trim($to));

        if ($type === OwnExport::TYPE_TAX_AUDIT && ! $this->auditSupported()) {
            throw ExportRefused::because('audit_not_supported');
        }

        $includePrivate = $type === OwnExport::TYPE_TAX_AUDIT
            ? ($includePrivateBuyerData ?? $this->privateBuyerDataDefault())
            : null;

        $export = DB::transaction(function () use ($tenantId, $actor, $type, $rangeKind, $range, $includePrivate): OwnExport {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');

            $running = OwnExport::query()
                ->where('tenant_id', $tenantId)
                ->where('type', $type)
                ->whereIn('status', [OwnExport::QUEUED, OwnExport::RUNNING])
                ->exists();

            if ($running) {
                throw ExportRefused::because('export_in_progress');
            }

            return OwnExport::query()->create([
                'tenant_id' => $tenantId,
                'type' => $type,
                'status' => OwnExport::QUEUED,
                'requested_by' => $actor->id,
                'range_kind' => $rangeKind,
                'range_from' => $range['from'],
                'range_to' => $range['to'],
                'series_id' => $range['series_id'],
                'include_private_buyer_data' => $includePrivate,
                'created_at' => now(),
            ]);
        });

        GenerateOwnExport::dispatch($tenantId, $export->id)->afterCommit();

        $this->audit->record(new AuditEntry(
            action: 'invoicing-own.export.requested',
            tenantId: $tenantId,
            actorId: $actor->id,
            subjectType: 'invoicing_own_exports',
            subjectId: $export->id,
            context: ['type' => $type, 'range_kind' => $rangeKind, 'from' => $range['from'], 'to' => $range['to'], 'include_private_buyer_data' => $includePrivate],
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: now()->toImmutable(),
        ));

        return $export;
    }

    public function privateBuyerDataDefault(): bool
    {
        return config('invoicing-own.exports.include_private_buyer_data') === true;
    }

    /**
     * @return list<OwnExport>
     *
     * @throws ExportRefused
     */
    public function recent(User $actor): array
    {
        $tenantId = $this->tenantId();
        $this->assertAvailable();
        $types = array_values(array_filter(
            [OwnExport::TYPE_TAX_AUDIT, OwnExport::TYPE_PDF_BUNDLE],
            fn (string $type): bool => $this->permissions->allows($actor, (string) self::permissionFor($type)),
        ));

        if ($types === []) {
            return [];
        }

        return array_values(OwnExport::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('type', $types)
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->all());
    }

    /**
     * @throws ExportRefused
     */
    public function find(User $actor, int $id): OwnExport
    {
        $tenantId = $this->tenantId();
        $export = OwnExport::query()->where('tenant_id', $tenantId)->whereKey($id)->first();

        if ($export === null) {
            throw ExportRefused::because('not_found');
        }

        $this->assertMayUse($actor, $export->type);

        return $export;
    }

    /**
     * @throws ExportRefused
     */
    public function readyFor(User $actor, int $id, ?string $ip, ?string $userAgent): OwnExport
    {
        $export = $this->find($actor, $id);

        if ($export->status === OwnExport::EXPIRED || ($export->expires_at !== null && $export->expires_at->lessThanOrEqualTo(now()))) {
            throw ExportRefused::because('expired');
        }

        if ($export->status !== OwnExport::READY || $export->file_path === null) {
            throw ExportRefused::because('not_ready');
        }

        $this->audit->record(new AuditEntry(
            action: 'invoicing-own.export.downloaded',
            tenantId: $export->tenant_id,
            actorId: $actor->id,
            subjectType: 'invoicing_own_exports',
            subjectId: $export->id,
            context: ['type' => $export->type],
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: now()->toImmutable(),
        ));

        return $export;
    }

    /**
     * @throws ExportRefused
     */
    private function assertMayUse(User $actor, string $type): int
    {
        $permission = self::permissionFor($type);

        if ($permission === null) {
            throw ExportRefused::because('invalid_type');
        }

        $tenantId = $this->tenantId();
        $this->assertAvailable();

        if (! $this->permissions->allows($actor, $permission)) {
            throw ExportRefused::because('not_authorized');
        }

        return $tenantId;
    }

    /**
     * @throws ExportRefused
     */
    private function assertAvailable(): void
    {
        if (! $this->activation->flagActive()) {
            throw ExportRefused::because('feature_disabled');
        }

        if (! $this->gate->packageEntitled()) {
            throw ExportRefused::because('package_not_entitled');
        }
    }

    /**
     * @throws ExportRefused
     */
    private function tenantId(): int
    {
        $tenantId = $this->tenants->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw ExportRefused::because('not_authorized');
        }

        return (int) $tenantId;
    }

    /**
     * @return array{from: string, to: string, series_id: int|null}
     *
     * @throws ExportRefused
     */
    private function resolveRange(int $tenantId, string $kind, string $from, string $to): array
    {
        if ($kind === 'date') {
            $start = $this->date($from);
            $end = $this->date($to);

            if ($start->greaterThan($end)) {
                throw ExportRefused::because('invalid_range');
            }

            return ['from' => $start->toDateString(), 'to' => $end->toDateString(), 'series_id' => null];
        }

        if ($kind !== 'number' || $from === '' || $to === '') {
            throw ExportRefused::because('invalid_range');
        }

        $first = OwnDocument::query()->where('tenant_id', $tenantId)->where('document_number', $from)->first();
        $last = OwnDocument::query()->where('tenant_id', $tenantId)->where('document_number', $to)->first();

        if ($first === null || $last === null) {
            throw ExportRefused::because('number_not_found');
        }

        if ($first->series_id !== $last->series_id) {
            throw ExportRefused::because('series_mismatch');
        }

        if ($first->sequence_number > $last->sequence_number) {
            throw ExportRefused::because('invalid_range');
        }

        return ['from' => $from, 'to' => $to, 'series_id' => $first->series_id];
    }

    /**
     * @throws ExportRefused
     */
    private function date(string $value): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === null || $date->toDateString() !== $value) {
            throw ExportRefused::because('invalid_range');
        }

        return $date;
    }

    private function auditSupported(): bool
    {
        foreach ($this->profiles->all() as $profile) {
            if ($profile instanceof TaxAuditDataSource) {
                return true;
            }
        }

        return false;
    }
}
