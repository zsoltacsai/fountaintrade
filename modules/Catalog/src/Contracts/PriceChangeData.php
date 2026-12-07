<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Money\Money;

final readonly class PriceChangeData
{
    public function __construct(
        public int $id,
        public int $productId,
        public ?Money $salePriceNet,
        public ?Money $salePriceGross,
        public ?Money $purchasePriceNet,
        public ?string $vatRateCode,
        public PriceChangeSource $source,
        public ?int $actorId,
        public ?int $importRunId,
        public CarbonImmutable $recordedAt,
    ) {}
}
