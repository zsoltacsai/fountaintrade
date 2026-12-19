<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

final readonly class FeedItem
{
    public function __construct(
        public string $id,
        public string $title,
        public string $description,
        public string $link,
        public string $imageLink,
        public bool $inStock,
        public string $price,
        public ?string $gtin,
        public ?string $brand = null,
    ) {}
}
