<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Events;

use Carbon\CarbonImmutable;

final readonly class MaterialShortageDetected
{
    public function __construct(
        public int $tenantId,
        public int $orderId,
        public int $productId,
        public int $locationId,
        public string $shortageQuantity,
        public ?int $actorId,
        public CarbonImmutable $occurredAt,
    ) {}
}
