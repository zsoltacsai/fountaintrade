<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Jobs\DispatchOutbound;
use FountainTrade\Core\Contracts\Features\FeatureFlags;

final readonly class OpenOrderMarker
{
    public function __construct(private OutboundMarker $marker, private FeatureFlags $features) {}

    /**
     * @param  list<int>  $productIds
     */
    public function mark(int $tenantId, array $productIds): void
    {
        $connectionIds = [];

        foreach (array_unique($productIds) as $productId) {
            foreach ($this->marker->markStock($tenantId, $productId, null) as $connectionId) {
                $connectionIds[$connectionId] = true;
            }
        }

        if ($connectionIds === [] || ! $this->features->active(OutboundDispatcher::FLAG)) {
            return;
        }

        foreach (array_keys($connectionIds) as $connectionId) {
            DispatchOutbound::dispatch($tenantId, $connectionId)->delay(now()->addSeconds(OutboundSettingsData::DEFAULT_DELAY + 1));
        }
    }
}
