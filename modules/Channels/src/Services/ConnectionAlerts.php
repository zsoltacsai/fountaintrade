<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Channels\Notifications\NoticeSender;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;

final readonly class ConnectionAlerts
{
    public function __construct(
        private ManagesTenantContext $tenants,
        private FeatureFlags $features,
        private NoticeSender $notices,
        private Cache $cache,
        private Config $config,
    ) {}

    public function send(): int
    {
        $sent = 0;

        $this->tenants->forEachTenant(function (string $tenantId) use (&$sent): void {
            if (! $this->features->active(SyncMonitor::FLAG)) {
                return;
            }

            foreach (Connection::query()->whereIn('status', [ConnectionStatus::AuthFailed->value, ConnectionStatus::Degraded->value, ConnectionStatus::Active->value])->get() as $connection) {
                foreach ($this->kinds($connection) as $kind => $replace) {
                    $key = $this->key($connection, $kind);

                    if (! $this->cache->add($key, 1, now()->addMinutes(max(1, (int) $this->config->get('channels.alert_interval_minutes', 60))))) {
                        continue;
                    }

                    if ($this->notices->send((int) $tenantId, $connection->id, $kind, ['name' => $connection->name, ...$replace])) {
                        $sent++;
                    } else {
                        $this->cache->forget($key);
                    }
                }
            }
        });

        return $sent;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function kinds(Connection $connection): array
    {
        $kinds = [];

        if ($connection->status === ConnectionStatus::AuthFailed) {
            $kinds['connection_auth_failed'] = [];
        }

        $hours = max(1, (int) $this->config->get('channels.degraded_alert_after_hours', 24));

        if ($connection->status === ConnectionStatus::Degraded && $connection->degraded_since !== null && $connection->degraded_since->lessThanOrEqualTo(now()->subHours($hours))) {
            $kinds['connection_degraded'] = ['hours' => (string) $hours];
        }

        $failed = OutboundItem::query()->where('connection_id', $connection->id)->where('status', OutboundItem::FAILED)->count();

        if ($failed > 0) {
            $kinds['outbound_failed_items'] = ['count' => (string) $failed];
        }

        return $kinds;
    }

    private function key(Connection $connection, string $kind): string
    {
        return 'channels:alert:'.$connection->tenant_id.':'.$connection->id.':'.$kind;
    }
}
