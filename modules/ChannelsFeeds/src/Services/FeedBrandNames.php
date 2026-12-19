<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use FountainTrade\Catalog\Contracts\ProductBrandCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;

final class FeedBrandNames
{
    /** @var array<int, string>|null */
    private ?array $names = null;

    public function __construct(private readonly ProductBrandCatalog $catalog) {}

    public function effective(FeedProfile $profile, ProductData $product): ?string
    {
        $own = $product->brandId === null ? null : ($this->names()[$product->brandId] ?? null);

        if ($own !== null) {
            return $own;
        }

        $fallback = FeedText::clean((string) $profile->default_brand, FeedProfiles::BRAND_LIMIT);

        return $fallback === '' ? null : $fallback;
    }

    /**
     * @return array<int, string>
     */
    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }

        $names = [];

        foreach ($this->catalog->all() as $brand) {
            $name = FeedText::clean($brand->name, FeedProfiles::BRAND_LIMIT);

            if ($name !== '') {
                $names[$brand->id] = $name;
            }
        }

        return $this->names = $names;
    }
}
