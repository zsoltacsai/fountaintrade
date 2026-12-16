<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Listeners;

use FountainTrade\Catalog\Events\ProductPriceChanged;
use FountainTrade\Channels\Jobs\DispatchOutbound;
use FountainTrade\Channels\Services\OutboundDispatcher;
use FountainTrade\Channels\Services\OutboundMarker;
use FountainTrade\Channels\Services\OutboundSettingsData;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;

final readonly class MarkPriceForOutbound
{
    public function __construct(
        private OutboundMarker $marker,
        private FeatureFlags $features,
        private ManagesTenantContext $tenants,
    ) {}

    public function handle(ProductPriceChanged $event): void
    {
        $connectionIds = $this->marker->markPrice($event->tenantId, $event->productId);

        if ($connectionIds === []) {
            return;
        }

        $enabled = $this->tenants->runAs($event->tenantId, fn (): bool => $this->features->active(OutboundDispatcher::PRICE_FLAG) && $this->features->active(OutboundDispatcher::FLAG));

        if (! $enabled) {
            return;
        }

        foreach ($connectionIds as $connectionId) {
            DispatchOutbound::dispatch($event->tenantId, $connectionId)->delay(now()->addSeconds(OutboundSettingsData::DEFAULT_DELAY + 1));
        }
    }
}
