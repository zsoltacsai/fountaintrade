<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use FountainTrade\Billing\Contracts\BillingCycle;

final readonly class SubscriptionChangeIntent
{
    public function __construct(
        public string $planSlug,
        public BillingCycle $cycle,
        public string $currency,
        public int $amountMinor,
        public string $operationKey,
        public bool $prorate = true,
    ) {}
}
