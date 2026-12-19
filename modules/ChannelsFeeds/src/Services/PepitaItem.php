<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

final readonly class PepitaItem
{
    /**
     * @param  list<array{id: int, name: string}>  $categories
     * @param  list<string>  $additionalPhotos
     */
    public function __construct(
        public string $id,
        public int $lastModified,
        public ?string $gtin,
        public string $productNumber,
        public string $name,
        public string $description,
        public ?string $brand,
        public string $currency,
        public string $price,
        public string $vatPercent,
        public ?string $discountedPrice,
        public array $categories,
        public string $imageUrl,
        public array $additionalPhotos,
        public string $productUrl,
        public bool $available,
        public string $quantity,
        public ?int $shippingDelayDays,
    ) {}
}
