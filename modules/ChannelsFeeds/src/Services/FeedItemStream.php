<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductBrandCatalog;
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
        private ProductBrandCatalog $brandCatalog,
    ) {}

    /**
     * @return iterable<FeedItem|null>
     */
    public function items(FeedProfile $profile): iterable
    {
        foreach ($this->entries($profile) as $entry) {
            yield $entry === null ? null : $this->items->make($profile, $entry->product, $entry->inStock, $entry->brand);
        }
    }

    /**
     * @return array<int, string>
     */
    private function brandNames(): array
    {
        $names = [];

        foreach ($this->brandCatalog->all() as $brand) {
            $name = FeedText::clean($brand->name, FeedProfiles::BRAND_LIMIT);

            if ($name !== '') {
                $names[$brand->id] = $name;
            }
        }

        return $names;
    }

    /**
     * @return iterable<FeedEntry|null>
     */
    public function entries(FeedProfile $profile, ?FeedStreamStats $stats = null): iterable
    {
        $rule = FeedSelectionRule::for($profile);
        $brands = $this->brandNames();
        $fallback = FeedText::clean((string) $profile->default_brand, FeedProfiles::BRAND_LIMIT);
        $since = CarbonImmutable::createFromTimestamp(0);
        $afterId = null;

        try {
            for ($page = 0; $page < self::MAX_PAGES; $page++) {
                $products = $this->catalog->changedSince($since, $afterId, self::PAGE);
                $totals = $this->stock->totals($products);
                $paths = $profile->format === FeedProfiles::FORMAT_PEPITA_XML ? $this->paths->forProducts(array_map(static fn (ProductData $product): int => $product->id, $products)) : [];

                foreach ($products as $product) {
                    if ($stats !== null) {
                        $stats->maxProductId = max($stats->maxProductId, $product->id);
                    }

                    if ($rule->allows($product)) {
                        $total = $totals[$product->id] ?? BigDecimal::zero();

                        yield new FeedEntry($product, $total->isPositive(), $total, $paths[$product->id] ?? [], ($product->brandId === null ? null : ($brands[$product->brandId] ?? null)) ?? ($fallback === '' ? null : $fallback));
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
