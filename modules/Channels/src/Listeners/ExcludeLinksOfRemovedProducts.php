<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Listeners;

use FountainTrade\Catalog\Events\ProductArchived;
use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Services\OutboundMarker;
use FountainTrade\Channels\Services\ProductLinks;

final readonly class ExcludeLinksOfRemovedProducts
{
    public function __construct(private ProductLinks $links, private OutboundMarker $marker) {}

    public function handle(ProductArchived|ProductDeleted $event): void
    {
        $synced = array_values(ProductLink::query()->withoutGlobalScopes()
            ->where('tenant_id', $event->tenantId)
            ->where('product_id', $event->productId)
            ->where('status', LinkStatus::Linked->value)
            ->whereNotNull('external_id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());

        $this->links->excludeProductEverywhere($event->tenantId, $event->productId);
        $this->marker->markLinks($event->tenantId, $synced);
    }
}
