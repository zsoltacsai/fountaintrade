<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordRetention;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionPolicy;
use FountainTrade\Core\Contracts\Privacy\TenantFinalization;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycleStatus;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycleType;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

final readonly class DatabaseTenantFinalization implements TenantFinalization
{
    public function __construct(
        private DatabaseManager $database,
        private ConfigRepository $config,
        private Filesystems $files,
        private AuditLog $audit,
        private RetentionPolicy $policy,
        private ExpiredRecordRetention $retention,
        private TenantDataPurge $purge,
    ) {}

    public function finalizeDue(?CarbonImmutable $now = null, bool $dryRun = false): array
    {
        $now ??= CarbonImmutable::now();
        $accountingRules = $this->accountingRuleIds();
        $finalized = [];

        $this->candidates()->each(function (Tenant $tenant) use ($accountingRules, $now, $dryRun, &$finalized): void {
            if (! $this->retentionElapsed($tenant, $accountingRules, $now)) {
                return;
            }

            if (! $dryRun && ! $this->finalize($tenant)) {
                return;
            }

            $finalized[] = $tenant->id;
        });

        return $finalized;
    }

    /**
     * @return list<string>
     */
    private function accountingRuleIds(): array
    {
        $ids = [];

        foreach ($this->policy->rules() as $rule) {
            if ($rule->accountingException && $rule->periodKind === RetentionPeriodKind::Accounting) {
                $ids[] = $rule->id;
            }
        }

        return $ids;
    }

    /**
     * @return Collection<int, Tenant>
     */
    private function candidates(): Collection
    {
        return Tenant::onlyTrashed()
            ->whereIn('id', $this->database->table('core_tenant_lifecycle_requests')
                ->select('tenant_id')
                ->where('type', TenantLifecycleType::Deletion->value)
                ->where('status', TenantLifecycleStatus::Completed->value))
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  list<string>  $ruleIds
     */
    private function retentionElapsed(Tenant $tenant, array $ruleIds, CarbonImmutable $now): bool
    {
        if ($tenant->deleted_at === null) {
            return false;
        }

        $deletedAt = CarbonImmutable::instance($tenant->deleted_at);

        foreach ($ruleIds as $ruleId) {
            $cutoff = $this->retention->cutoffFor($ruleId, $tenant->country_code, $now);

            if ($cutoff === null || $cutoff->lessThanOrEqualTo($deletedAt)) {
                return false;
            }
        }

        return true;
    }

    private function finalize(Tenant $tenant): bool
    {
        $tenantId = $tenant->id;

        try {
            $removed = $this->database->transaction(function () use ($tenant): array {
                $removed = $this->purge->purge($tenant->id);
                $tenant->forceDelete();

                return $removed;
            });

        } catch (Throwable $error) {
            report($error);

            return false;
        }

        $directoryRemoved = $this->removeExports($tenantId);

        $this->audit->record(new AuditEntry(
            action: self::ACTION,
            actorType: 'system',
            subjectType: 'tenant',
            subjectId: $tenantId,
            context: ['purged' => $removed, 'exports_removed' => $directoryRemoved],
        ));

        return true;
    }

    private function removeExports(int $tenantId): bool
    {
        try {
            $this->files->disk($this->disk())->deleteDirectory('tenant-exports/'.$tenantId);
        } catch (Throwable $error) {
            report($error);

            return false;
        }

        return true;
    }

    private function disk(): string
    {
        $disk = $this->config->get('core_privacy.export_disk');

        return is_string($disk) && $disk !== '' ? $disk : (string) $this->config->get('filesystems.default', 'local');
    }
}
