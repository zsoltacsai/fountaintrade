<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

use Carbon\CarbonImmutable;

final readonly class SubscriptionData
{
    /**
     * @param  list<string>  $addons
     */
    public function __construct(
        public string $publicId,
        public int $tenantId,
        public SubscriptionStatus $status,
        public BillingMode $billingMode,
        public string $planSlug,
        public ?CarbonImmutable $compedUntil,
        public ?CarbonImmutable $canceledAt,
        public ?CarbonImmutable $trialEndsAt = null,
        public ?CarbonImmutable $graceEndsAt = null,
        public ?CarbonImmutable $readOnlySince = null,
        public array $addons = [],
    ) {}
}
