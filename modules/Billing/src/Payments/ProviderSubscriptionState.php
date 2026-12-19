<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use Carbon\CarbonImmutable;

final readonly class ProviderSubscriptionState
{
    /**
     * @param  list<string>  $addons
     */
    public function __construct(
        public string $ref,
        public ProviderSubscriptionStatus $status,
        public string $clientReference,
        public string $planSlug,
        public bool $livemode,
        public ?CarbonImmutable $currentPeriodEnd,
        public ?int $amountMinor = null,
        public ?string $currency = null,
        public bool $cancelAtPeriodEnd = false,
        public ?string $cycle = null,
        public ?string $customerRef = null,
        public array $addons = [],
    ) {}
}
