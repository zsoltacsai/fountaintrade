<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionStatus;

final readonly class AppliedTransition
{
    public function __construct(
        public SubscriptionData $data,
        public int $subscriptionId,
        public ?SubscriptionStatus $previousStatus,
        public ?string $previousPlanSlug,
    ) {}
}
