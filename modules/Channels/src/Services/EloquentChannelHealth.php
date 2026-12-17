<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ChannelHealth;
use FountainTrade\Channels\Contracts\ChannelHealthReport;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Models\Connection;
use Illuminate\Contracts\Config\Repository;

final readonly class EloquentChannelHealth implements ChannelHealth
{
    public function __construct(private Repository $config) {}

    public function report(): ChannelHealthReport
    {
        $hours = max(1, (int) $this->config->get('channels.degraded_alert_after_hours', 24));
        $base = Connection::query()->withoutGlobalScopes()->where('status', '!=', ConnectionStatus::Revoked->value);

        $byStatus = array_map('intval', (clone $base)->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->all());

        return new ChannelHealthReport(
            total: array_sum($byStatus),
            byStatus: $byStatus,
            live: (clone $base)->where('mode', ConnectionMode::Live->value)->count(),
            shadow: (clone $base)->where('mode', ConnectionMode::Shadow->value)->count(),
            degradedTooLong: (clone $base)
                ->where('status', ConnectionStatus::Degraded->value)
                ->whereNotNull('degraded_since')
                ->where('degraded_since', '<=', now()->subHours($hours))
                ->count(),
            degradedAfterHours: $hours,
        );
    }
}
