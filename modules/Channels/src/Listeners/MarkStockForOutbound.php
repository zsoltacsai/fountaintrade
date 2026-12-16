<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Listeners;

use FountainTrade\Channels\Jobs\DispatchOutbound;
use FountainTrade\Channels\Services\OutboundMarker;
use FountainTrade\Channels\Services\OutboundSettingsData;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Inventory\Events\StockChanged;

final readonly class MarkStockForOutbound
{
    public function __construct(
        private OutboundMarker $marker,
        private FeatureFlags $features,
        private ManagesTenantContext $tenants,
    ) {}

    public function handle(StockChanged $event): void
    {
        $connectionIds = $this->marker->markStock($event->tenantId, $event->productId, $event->locationId);

        if ($connectionIds === []) {
            return;
        }

        $enabled = $this->tenants->runAs($event->tenantId, fn (): bool => $this->features->active('channels.stock-sync'));

        if (! $enabled) {
            return;
        }

        foreach ($connectionIds as $connectionId) {
            DispatchOutbound::dispatch($event->tenantId, $connectionId)->delay(now()->addSeconds(OutboundSettingsData::DEFAULT_DELAY + 1));
        }
    }
}
