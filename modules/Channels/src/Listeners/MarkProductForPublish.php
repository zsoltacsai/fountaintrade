<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Listeners;

use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Jobs\PublishProducts;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Services\OutboundSettingsData;
use FountainTrade\Channels\Services\ProductPublisher;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;

final readonly class MarkProductForPublish
{
    public function __construct(private FeatureFlags $features, private ManagesTenantContext $tenants) {}

    public function handle(ProductUpdated $event): void
    {
        $query = ProductLink::query()->withoutGlobalScopes()
            ->where('tenant_id', $event->tenantId)
            ->where('product_id', $event->productId)
            ->where('status', LinkStatus::Linked->value)
            ->whereNotNull('publish_key')
            ->whereNotNull('external_id');

        $connectionIds = (clone $query)->distinct()->pluck('connection_id')->map(static fn (mixed $id): int => (int) $id)->all();

        if ($connectionIds === []) {
            return;
        }

        $query->update(['product_dirty_at' => now(), 'updated_at' => now()]);

        if (! $this->tenants->runAs($event->tenantId, fn (): bool => $this->features->active(ProductPublisher::FLAG))) {
            return;
        }

        foreach ($connectionIds as $connectionId) {
            PublishProducts::dispatch($event->tenantId, $connectionId)->delay(now()->addSeconds(OutboundSettingsData::DEFAULT_DELAY + 1));
        }
    }
}
