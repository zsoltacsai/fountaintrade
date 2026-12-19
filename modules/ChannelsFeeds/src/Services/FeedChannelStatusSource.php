<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use FountainTrade\Channels\Contracts\ProductChannelStatus;
use FountainTrade\Channels\Contracts\ProductChannelStatusSource;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use Illuminate\Support\Facades\Gate;

final readonly class FeedChannelStatusSource implements ProductChannelStatusSource
{
    public function __construct(
        private FeedGate $gate,
        private FeedSelections $selections,
    ) {}

    public function statusesFor(array $products): array
    {
        if ($products === [] || ! $this->gate->open() || ! Gate::allows(FeedGate::VIEW)) {
            return [];
        }

        $statuses = [];

        foreach (FeedProfile::query()->where('tenant_id', $this->gate->tenantId())->orderBy('name')->orderBy('id')->get() as $profile) {
            $url = route('channels.feeds.products', $profile->id);

            foreach ($this->selections->rowsFor($profile, $products) as $productId => $row) {
                [$state, $reasons] = $this->classify($profile, $row);

                $statuses[$productId][] = new ProductChannelStatus('feed:'.$profile->id, ProductChannelStatus::KIND_FEED, $profile->name, $state, $reasons, $url);
            }
        }

        return $statuses;
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private function classify(FeedProfile $profile, FeedProductRow $row): array
    {
        if (in_array('not_selected', $row->reasons, true)) {
            return [ProductChannelStatus::STATE_OUT, ['not_selected']];
        }

        if ($row->reasons !== []) {
            return [ProductChannelStatus::STATE_PROBLEM, $row->reasons];
        }

        return $profile->enabled
            ? [ProductChannelStatus::STATE_IN, []]
            : [ProductChannelStatus::STATE_OUT, ['feed_disabled']];
    }
}
