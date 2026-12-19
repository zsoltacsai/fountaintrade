<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Listeners;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Services\ProductPublisher;
use FountainTrade\Channels\Services\PublishSelectionRule;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;

final readonly class AutoPublishProduct
{
    public function __construct(
        private FeatureFlags $features,
        private ManagesTenantContext $tenants,
        private ProductCatalog $catalog,
        private ProductPublisher $publisher,
    ) {}

    public function handle(ProductCreated|ProductUpdated $event): void
    {
        $connections = Connection::query()->withoutGlobalScopes()
            ->where('tenant_id', $event->tenantId)
            ->where('publish_auto', true)
            ->where('status', ConnectionStatus::Active->value)
            ->get();

        if ($connections->isEmpty()) {
            return;
        }

        $this->tenants->runAs($event->tenantId, function () use ($event, $connections): void {
            if (! $this->features->active(ProductPublisher::FLAG)) {
                return;
            }

            $product = $this->catalog->find($event->productId);

            if ($product === null || ! $product->active || $product->archived) {
                return;
            }

            foreach ($connections as $connection) {
                $linked = ProductLink::query()->withoutGlobalScopes()
                    ->where('tenant_id', $event->tenantId)
                    ->where('connection_id', $connection->id)
                    ->where('product_id', $event->productId)
                    ->exists();

                if ($linked || ! PublishSelectionRule::for($connection)->allows($product)) {
                    continue;
                }

                try {
                    $this->publisher->requestAutomatic($connection->id, [$event->productId]);
                } catch (InvalidChannelOperation) {
                }
            }
        });
    }
}
