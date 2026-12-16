<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Models\SyncRun;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\DB;

final readonly class ChannelsPruner
{
    private const int CHUNK = 1000;

    public function __construct(private InboundLog $inbound, private Repository $config) {}

    /**
     * @return array{inbound_events: int, sync_runs: int}
     */
    public function prune(bool $dryRun = false): array
    {
        return [
            'inbound_events' => $this->inbound->prune($dryRun),
            'sync_runs' => $this->runs($dryRun),
        ];
    }

    private function runs(bool $dryRun): int
    {
        $days = max(1, (int) $this->config->get('channels.sync_run_retention_days', 90));
        $cutoff = now()->subDays($days);
        $finished = [SyncRun::READY, SyncRun::CLOSED, SyncRun::CANCELLED, SyncRun::FAILED];

        if ($dryRun) {
            return DB::table('channels_sync_runs')->whereIn('status', $finished)->where('updated_at', '<', $cutoff)->count();
        }

        $removed = 0;

        do {
            $deleted = DB::table('channels_sync_runs')->whereIn('status', $finished)->where('updated_at', '<', $cutoff)->limit(self::CHUNK)->delete();
            $removed += $deleted;
        } while ($deleted > 0);

        return $removed;
    }
}
