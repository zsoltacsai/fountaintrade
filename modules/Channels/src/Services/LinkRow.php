<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\LinkStatus;

final readonly class LinkRow
{
    public function __construct(
        public int $id,
        public int $productId,
        public ?string $productSku,
        public ?string $productName,
        public ?string $externalId,
        public ?string $externalSku,
        public LinkStatus $status,
        public string $matchedBy,
    ) {}
}
