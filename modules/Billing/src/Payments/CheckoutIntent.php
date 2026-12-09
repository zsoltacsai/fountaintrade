<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use FountainTrade\Billing\Contracts\BillingCycle;

final readonly class CheckoutIntent
{
    /**
     * @param  list<string>  $addons
     */
    public function __construct(
        public string $clientReference,
        public string $planSlug,
        public array $addons,
        public BillingCycle $cycle,
        public string $currency,
        public int $amountMinor,
        public string $successUrl,
        public string $cancelUrl,
        public string $operationKey,
    ) {}
}
