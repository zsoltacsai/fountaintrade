<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\ProductChannelStatus;
use FountainTrade\Channels\Contracts\ProductChannelStatusSource;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Support\Facades\Gate;

final readonly class StoreChannelStatusSource implements ProductChannelStatusSource
{
    private const array LIVE = [ConnectionStatus::Active, ConnectionStatus::Degraded, ConnectionStatus::Paused];

    public function __construct(private FeatureFlags $features) {}

    public function statusesFor(array $products): array
    {
        if ($products === [] || ! Gate::allows(ProductLinks::VIEW)) {
            return [];
        }

        $publishing = $this->features->active(ProductPublisher::FLAG);
        $statuses = [];

        foreach (Connection::query()->orderBy('name')->orderBy('id')->get() as $connection) {
            if (! in_array($connection->status, self::LIVE, true)) {
                continue;
            }

            $rule = $publishing ? PublishSelectionRule::for($connection) : null;
            $links = $this->links($connection, $products);
            $url = $publishing ? route('channels.publish.show', $connection->id) : route('channels.connections.show', $connection->id);

            foreach ($products as $product) {
                [$state, $reasons] = $this->classify($links[$product->id] ?? null, $product, $rule);

                $statuses[$product->id][] = new ProductChannelStatus('connection:'.$connection->id, ProductChannelStatus::KIND_STORE, $connection->name, $state, $reasons, $url);
            }
        }

        return $statuses;
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private function classify(?ProductLink $link, ProductData $product, ?PublishSelectionRule $rule): array
    {
        if ($link === null) {
            if (trim($product->sku) === '') {
                return [ProductChannelStatus::STATE_PROBLEM, ['sku_missing']];
            }

            if ($rule === null) {
                return [ProductChannelStatus::STATE_OUT, ['not_linked']];
            }

            return $rule->allows($product)
                ? [ProductChannelStatus::STATE_PENDING, ['waiting_for_publish']]
                : [ProductChannelStatus::STATE_OUT, ['not_selected']];
        }

        return match ($link->status) {
            LinkStatus::Linked => [ProductChannelStatus::STATE_IN, []],
            LinkStatus::Publishing => $link->warning !== null
                ? [ProductChannelStatus::STATE_PROBLEM, ['conflict']]
                : [ProductChannelStatus::STATE_PENDING, ['publishing']],
            LinkStatus::Conflict => [ProductChannelStatus::STATE_PROBLEM, ['conflict']],
            LinkStatus::Broken => [ProductChannelStatus::STATE_PROBLEM, ['broken']],
            LinkStatus::Excluded => [ProductChannelStatus::STATE_OUT, ['excluded']],
        };
    }

    /**
     * @param  list<ProductData>  $products
     * @return array<int, ProductLink>
     */
    private function links(Connection $connection, array $products): array
    {
        $links = [];

        foreach (ProductLink::query()
            ->where('tenant_id', $connection->tenant_id)
            ->where('connection_id', $connection->id)
            ->whereIn('product_id', array_map(static fn (ProductData $product): int => $product->id, $products))
            ->get() as $link) {
            $links[$link->product_id] = $link;
        }

        return $links;
    }
}
