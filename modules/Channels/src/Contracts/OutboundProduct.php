<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class OutboundProduct
{
    public function __construct(
        public string $publishKey,
        public ?string $externalId,
        public string $sku,
        public string $name,
        public ?string $description,
        public ?int $priceMinor,
        public string $currencyCode,
        public ?string $stockQuantity,
        public bool $draft = true,
        public ?OutboundImage $image = null,
    ) {}
}
