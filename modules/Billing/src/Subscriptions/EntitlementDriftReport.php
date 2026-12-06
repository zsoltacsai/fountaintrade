<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

final readonly class EntitlementDriftReport
{
    public function __construct(
        public EntitlementState $expected,
        public ?EntitlementState $actual,
    ) {}
}
