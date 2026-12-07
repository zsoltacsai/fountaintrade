<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Events;

use Carbon\CarbonImmutable;

final readonly class ProductPriceChanged
{
    public function __construct(
        public int $tenantId,
        public int $productId,
        public string $sku,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
        public ?int $importRunId = null,
    ) {}
}
