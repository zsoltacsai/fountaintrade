<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

final readonly class FeedProductRow
{
    public function __construct(
        public int $id,
        public string $sku,
        public string $name,
        public ?string $category,
        public ?string $price,
        public bool $inFeed,
    ) {}
}
