<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\ChannelsFeeds\Models\FeedSelection;

final class FeedSelectionRule
{
    /**
     * @param  array<int, true>  $included
     * @param  array<int, true>  $excluded
     * @param  list<int>  $categoryIds
     */
    private function __construct(
        private readonly string $scope,
        private readonly array $included,
        private readonly array $excluded,
        private readonly array $categoryIds,
    ) {}

    public static function for(FeedProfile $profile): self
    {
        $included = [];
        $excluded = [];

        $rows = FeedSelection::query()
            ->where('tenant_id', $profile->tenant_id)
            ->where('profile_id', $profile->id)
            ->toBase()
            ->select(['product_id', 'mode'])
            ->cursor();

        foreach ($rows as $row) {
            if ($row->mode === FeedSelection::INCLUDE) {
                $included[(int) $row->product_id] = true;
            } else {
                $excluded[(int) $row->product_id] = true;
            }
        }

        return new self($profile->scope, $included, $excluded, array_values(array_map(intval(...), $profile->category_ids ?? [])));
    }

    public function allows(ProductData $product): bool
    {
        if ($this->scope === FeedProfile::SCOPE_SELECTED) {
            return isset($this->included[$product->id]);
        }

        if (isset($this->excluded[$product->id])) {
            return false;
        }

        return $this->categoryIds === [] || ($product->categoryId !== null && in_array($product->categoryId, $this->categoryIds, true));
    }
}
