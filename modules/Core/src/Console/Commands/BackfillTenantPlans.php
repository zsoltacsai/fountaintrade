<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

final class BackfillTenantPlans extends Command
{
    public const string NAME = 'ft:tenants:backfill-plans';

    public const string SOURCE = 'backfill:no-plan';

    protected $signature = 'ft:tenants:backfill-plans
        {--plan= : Plan slug instead of core_tenancy.registration.backfill_plan}
        {--dry-run : Report the number of tenants without a plan}';

    protected $description = 'Give every active tenant without a plan the fallback plan (idempotent)';

    public function handle(
        DatabaseManager $database,
        ConfigRepository $config,
        PlanRepository $plans,
        Entitlements $entitlements,
    ): int {
        $candidates = $this->candidateIds($database);

        if ($candidates === []) {
            $this->info('Every tenant already has a plan.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run') === true) {
            $this->info(sprintf('Would assign a plan to %d tenants.', count($candidates)));

            return self::SUCCESS;
        }

        $option = $this->option('plan');
        $configured = $config->get('core_tenancy.registration.backfill_plan', 'business');
        $slug = is_string($option) && $option !== '' ? $option : (is_string($configured) ? $configured : 'business');

        if ($plans->find($slug) === null) {
            $this->error(sprintf('Plan [%s] does not exist; run ft:plans:seed first.', $slug));

            return self::FAILURE;
        }

        $assigned = 0;
        $failed = 0;

        foreach ($candidates as $tenantId) {
            try {
                $assigned += $this->assign($database, $entitlements, $tenantId, $slug) ? 1 : 0;
            } catch (UniqueConstraintViolationException) {
                continue;
            } catch (Throwable $error) {
                report($error);
                $failed++;
            }
        }

        $this->info(sprintf('Assigned plan [%s] to %d tenants.', $slug, $assigned));

        if ($failed > 0) {
            $this->error(sprintf('%d tenants could not be processed; run the command again.', $failed));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return list<int>
     */
    private function candidateIds(DatabaseManager $database): array
    {
        return array_values($database->table('tenants')
            ->whereNull('deleted_at')
            ->whereNotExists(static fn (Builder $query) => $query
                ->selectRaw('1')
                ->from('core_tenant_entitlements')
                ->whereColumn('core_tenant_entitlements.tenant_id', 'tenants.id'))
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }

    private function assign(DatabaseManager $database, Entitlements $entitlements, int $tenantId, string $slug): bool
    {
        return (bool) $database->transaction(function () use ($database, $entitlements, $tenantId, $slug): bool {
            $tenant = $database->table('tenants')->where('id', $tenantId)->whereNull('deleted_at')->lockForUpdate()->first();

            if ($tenant === null || $database->table('core_tenant_entitlements')->where('tenant_id', $tenantId)->lockForUpdate()->exists()) {
                return false;
            }

            $entitlements->assignPlanForTenant($tenantId, $slug, [], 'system', self::SOURCE);

            return true;
        });
    }
}
