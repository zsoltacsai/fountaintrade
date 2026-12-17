<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Models\SyncRun;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\DB;

final readonly class ChannelsPruner
{
    private const int CHUNK = 1000;

    public function __construct(private InboundLog $inbound, private ManagesTenantContext $tenants, private Repository $config) {}

    /**
     * @return array{inbound_events: int, sync_runs: int}
     */
    public function prune(bool $dryRun = false): array
    {
        $total = ['inbound_events' => 0, 'sync_runs' => 0];

        $this->tenants->forEachTenant(function (string $tenantId) use (&$total, $dryRun): void {
            $result = $this->pruneTenant((int) $tenantId, $dryRun);
            $total['inbound_events'] += $result['inbound_events'];
            $total['sync_runs'] += $result['sync_runs'];
        });

        return $total;
    }

    /**
     * @return array{inbound_events: int, sync_runs: int}
     */
    public function pruneTenant(int $tenantId, bool $dryRun = false): array
    {
        return [
            'inbound_events' => $this->inbound->pruneTenant($tenantId, $dryRun),
            'sync_runs' => $this->runs($tenantId, $dryRun),
        ];
    }

    private function runs(int $tenantId, bool $dryRun): int
    {
        $days = max(1, (int) $this->config->get('channels.sync_run_retention_days', 90));
        $cutoff = now()->subDays($days);
        $finished = [SyncRun::READY, SyncRun::CLOSED, SyncRun::CANCELLED, SyncRun::FAILED];
        $expired = fn () => DB::table('channels_sync_runs')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', $finished)
            ->where('updated_at', '<', $cutoff);

        if ($dryRun) {
            return $expired()->count();
        }

        $removed = 0;

        do {
            $deleted = $expired()->limit(self::CHUNK)->delete();
            $removed += $deleted;
        } while ($deleted > 0);

        return $removed;
    }
}
