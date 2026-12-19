<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use Carbon\CarbonImmutable;

final readonly class FeedProfileSummary
{
    public function __construct(
        public int $id,
        public string $name,
        public string $format,
        public string $locale,
        public string $currencyCode,
        public bool $onlyInStock,
        public bool $enabled,
        public string $scope,
        public ?string $defaultBrand,
        public ?CarbonImmutable $tokenRotatedAt,
        public ?int $shippingDelayDays = null,
        public ?string $additionalImageTemplate = null,
        public int $additionalImageCount = 0,
    ) {}
}
