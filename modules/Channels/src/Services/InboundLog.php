<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Jobs\ProcessInboundEvent;
use FountainTrade\Channels\Models\InboundEvent;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\DB;

final readonly class InboundLog
{
    private const int CHUNK = 1000;

    public function __construct(private Repository $config, private ManagesTenantContext $tenants) {}

    public function requeueStale(): int
    {
        $after = max(30, (int) $this->config->get('channels.inbound_requeue_after_seconds', 120));
        $rows = DB::table('channels_inbound_events')
            ->where('status', InboundEvent::RECEIVED)
            ->where('received_at', '<', now()->subSeconds($after))
            ->orderBy('id')
            ->limit(self::CHUNK)
            ->get(['id', 'tenant_id']);

        foreach ($rows as $row) {
            ProcessInboundEvent::dispatch((int) $row->tenant_id, (int) $row->id);
        }

        return $rows->count();
    }

    public function prune(bool $dryRun = false): int
    {
        $removed = 0;

        $this->tenants->forEachTenant(function (string $tenantId) use (&$removed, $dryRun): void {
            $removed += $this->pruneTenant((int) $tenantId, $dryRun);
        });

        return $removed;
    }

    public function pruneTenant(int $tenantId, bool $dryRun = false): int
    {
        $days = max(1, (int) $this->config->get('channels.inbound_retention_days', 30));
        $cutoff = now()->subDays($days);
        $closed = [InboundEvent::PROCESSED, InboundEvent::IGNORED, InboundEvent::FAILED];
        $expired = fn () => DB::table('channels_inbound_events')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', $closed)
            ->where('received_at', '<', $cutoff);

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
