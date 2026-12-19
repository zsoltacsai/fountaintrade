<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ProductChannelStatus;

final readonly class ChannelProductRow
{
    /**
     * @param  list<ProductChannelStatus>  $statuses
     */
    public function __construct(
        public int $id,
        public string $sku,
        public string $name,
        public ?string $category,
        public array $statuses,
        public bool $needsAttention,
    ) {}
}
