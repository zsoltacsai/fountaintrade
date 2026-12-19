<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductCategoryPaths;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;

final readonly class FeedItemStream
{
    public const int PAGE = 500;

    public const int MAX_PAGES = 200;

    public function __construct(
        private ProductCatalog $catalog,
        private FeedStockLookup $stock,
        private FeedItemFactory $items,
        private ProductCategoryPaths $paths,
        private FeedBrandNames $brands,
        private FeedPromotions $promotions,
    ) {}

    /**
     * @return iterable<FeedItem|null>
     */
    public function items(FeedProfile $profile): iterable
    {
        foreach ($this->entries($profile) as $entry) {
            yield $entry === null ? null : $this->items->make($profile, $entry->product, $entry->inStock, $entry->brand, $entry->promotion, $entry->categories);
        }
    }

    /**
     * @return iterable<FeedEntry|null>
     */
    public function entries(FeedProfile $profile, ?FeedStreamStats $stats = null): iterable
    {
        $rule = FeedSelectionRule::for($profile);
        $since = CarbonImmutable::createFromTimestamp(0);
        $afterId = null;

        try {
            for ($page = 0; $page < self::MAX_PAGES; $page++) {
                $products = $this->catalog->changedSince($since, $afterId, self::PAGE);
                $totals = $this->stock->totals($products);
                $promotions = $this->promotions->forProducts(array_map(static fn (ProductData $product): int => $product->id, $products));
                $now = CarbonImmutable::now();
                $paths = in_array($profile->format, [FeedProfiles::FORMAT_PEPITA_XML, FeedProfiles::FORMAT_GOOGLE_MERCHANT], true) ? $this->paths->forProducts(array_map(static fn (ProductData $product): int => $product->id, $products)) : [];

                foreach ($products as $product) {
                    if ($stats !== null) {
                        $stats->maxProductId = max($stats->maxProductId, $product->id);
                    }

                    if ($rule->allows($product)) {
                        $total = $totals[$product->id] ?? BigDecimal::zero();

                        yield new FeedEntry($product, $total->isPositive(), $total, $paths[$product->id] ?? [], $this->brands->effective($profile, $product), isset($promotions[$product->id]) && $promotions[$product->id]->isActiveAt($now) ? $promotions[$product->id] : null);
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
