<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class OrderApprovalResult
{
    /**
     * @param  list<int>  $movementIds
     * @param  list<OrderShortage>  $shortages
     */
    public function __construct(
        public int $orderId,
        public string $status,
        public bool $replayed = false,
        public array $movementIds = [],
        public array $shortages = [],
    ) {}

    public function succeeded(): bool
    {
        return $this->shortages === [];
    }
}
