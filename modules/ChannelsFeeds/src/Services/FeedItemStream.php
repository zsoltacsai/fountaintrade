<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;

final readonly class FeedItemStream
{
    public const int PAGE = 500;

    public const int MAX_PAGES = 200;

    public function __construct(
        private ProductCatalog $catalog,
        private FeedStockLookup $stock,
        private FeedItemFactory $items,
    ) {}

    /**
     * @return iterable<FeedItem|null>
     */
    public function items(FeedProfile $profile): iterable
    {
        $rule = FeedSelectionRule::for($profile);
        $since = CarbonImmutable::createFromTimestamp(0);
        $afterId = null;

        try {
            for ($page = 0; $page < self::MAX_PAGES; $page++) {
                $products = $this->catalog->changedSince($since, $afterId, self::PAGE);
                $levels = $this->stock->inStock($products);

                foreach ($products as $product) {
                    if ($rule->allows($product)) {
                        yield $this->items->make($profile, $product, $levels[$product->id] ?? false);
                    }
                }

                yield null;
                $last = end($products);

                if (count($products) < self::PAGE || $last === false || $last->updatedAt === null) {
                    break;
                }

                $since = $last->updatedAt;
                $afterId = $last->id;
            }
        } catch (CatalogUnavailable) {
        }
    }
}
