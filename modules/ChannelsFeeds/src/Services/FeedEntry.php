<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use Brick\Math\BigDecimal;
use FountainTrade\Catalog\Contracts\ProductCategoryData;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\ChannelsFeeds\Models\FeedPromotion;

final readonly class FeedEntry
{
    /**
     * @param  list<ProductCategoryData>  $categories
     */
    public function __construct(
        public ProductData $product,
        public bool $inStock,
        public BigDecimal $quantity,
        public array $categories = [],
        public ?string $brand = null,
        public ?FeedPromotion $promotion = null,
    ) {}
}
