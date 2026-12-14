<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Listeners;

use FountainTrade\Catalog\Events\ProductArchived;
use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Channels\Services\ProductLinks;

final readonly class ExcludeLinksOfRemovedProducts
{
    public function __construct(private ProductLinks $links) {}

    public function handle(ProductArchived|ProductDeleted $event): void
    {
        $this->links->excludeProductEverywhere($event->tenantId, $event->productId);
    }
}
