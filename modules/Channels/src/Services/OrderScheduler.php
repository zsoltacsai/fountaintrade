<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Jobs\PollOrders;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;

final readonly class OrderScheduler
{
    public function __construct(private ManagesTenantContext $tenants, private FeatureFlags $features, private OrderPoller $poller) {}

    public function dispatchDue(): int
    {
        $dispatched = 0;

        $this->tenants->forEachTenant(function (string $tenantId) use (&$dispatched): void {
            if (! $this->features->active(OrderIngest::FLAG)) {
                return;
            }

            $connections = Connection::query()
                ->whereIn('status', [ConnectionStatus::Active->value, ConnectionStatus::Degraded->value])
                ->get();

            foreach ($connections as $connection) {
                if ($this->poller->isDue($connection)) {
                    PollOrders::dispatch((int) $tenantId, $connection->id);
                    $dispatched++;
                }
            }
        });

        return $dispatched;
    }
}
