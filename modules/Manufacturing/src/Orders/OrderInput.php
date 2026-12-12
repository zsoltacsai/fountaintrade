<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

final readonly class OrderInput
{
    public function __construct(
        public int $productId,
        public int $locationId,
        public string $plannedQuantity,
        public ?string $dueOn = null,
        public ?string $note = null,
    ) {}
}
