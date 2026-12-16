<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;

final readonly class DeviationRow
{
    public function __construct(
        public int $itemId,
        public string $kind,
        public int $productId,
        public ?string $productSku,
        public ?string $externalId,
        public string $quantityToSend,
        public ?CarbonImmutable $computedAt,
    ) {}
}
