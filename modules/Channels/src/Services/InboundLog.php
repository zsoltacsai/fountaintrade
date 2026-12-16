<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Jobs\ProcessInboundEvent;
use FountainTrade\Channels\Models\InboundEvent;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\DB;

final readonly class InboundLog
{
    private const int CHUNK = 1000;

    public function __construct(private Repository $config) {}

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
        $days = max(1, (int) $this->config->get('channels.inbound_retention_days', 30));
        $removed = 0;

        if ($dryRun) {
            return DB::table('channels_inbound_events')->where('received_at', '<', now()->subDays($days))->count();
        }

        do {
            $deleted = DB::table('channels_inbound_events')
                ->where('received_at', '<', now()->subDays($days))
                ->limit(self::CHUNK)
                ->delete();
            $removed += $deleted;
        } while ($deleted > 0);

        return $removed;
    }
}
