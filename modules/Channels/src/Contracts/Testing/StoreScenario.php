<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts\Testing;

use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteProduct;

final readonly class StoreScenario
{
    /**
     * @param  list<RemoteProduct>  $products
     * @param  list<RemoteOrder>  $orders
     * @param  list<string>  $rejectedExternalIds
     * @param  list<string>  $missingExternalIds
     */
    public function __construct(
        public array $products = [],
        public array $orders = [],
        public ?ConnectorFailureReason $failure = null,
        public ?int $failureRetryAfter = null,
        public array $rejectedExternalIds = [],
        public array $missingExternalIds = [],
        public bool $loseCreateResponse = false,
    ) {}

    public function withFailure(ConnectorFailureReason $reason, ?int $retryAfter = null): self
    {
        return new self($this->products, $this->orders, $reason, $retryAfter, $this->rejectedExternalIds, $this->missingExternalIds, $this->loseCreateResponse);
    }
}
