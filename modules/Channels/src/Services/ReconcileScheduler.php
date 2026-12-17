<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Jobs\ReconcileConnection;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\SyncRun;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Contracts\Config\Repository;

final readonly class ReconcileScheduler
{
    public const int HALT_HOLD_DAYS = 7;

    public function __construct(private ManagesTenantContext $tenants, private FeatureFlags $features, private Repository $config) {}

    public function dispatchDue(): int
    {
        $dispatched = 0;

        $this->tenants->forEachTenant(function (string $tenantId) use (&$dispatched): void {
            if (! $this->features->active(SyncMonitor::FLAG)) {
                return;
            }

            $connections = Connection::query()
                ->whereIn('status', [ConnectionStatus::Active->value, ConnectionStatus::Degraded->value])
                ->get();

            foreach ($connections as $connection) {
                if ($this->isDue($connection)) {
                    ReconcileConnection::dispatch((int) $tenantId, $connection->id);
                    $dispatched++;
                }
            }
        });

        return $dispatched;
    }

    public function isDue(Connection $connection): bool
    {
        if ($connection->throttled_until !== null && $connection->throttled_until->isAfter(now())) {
            return false;
        }

        $latest = SyncRun::query()
            ->where('connection_id', $connection->id)
            ->where('stream', Reconciler::STREAM)
            ->orderByDesc('id')
            ->first();

        if ($latest === null || $latest->started_at === null) {
            return true;
        }

        if ($latest->status === SyncRun::RUNNING) {
            return $latest->started_at->addMinutes(Reconciler::STALE_RUN_MINUTES)->lessThanOrEqualTo(now());
        }

        $hours = max(1, (int) $this->config->get('channels.reconcile_interval_hours', 24));
        $hold = $latest->status === SyncRun::READY && ($latest->summary['halted'] ?? 0) === 1 ? self::HALT_HOLD_DAYS * 24 : $hours;

        return $latest->started_at->addHours($hold)->lessThanOrEqualTo(now());
    }
}
