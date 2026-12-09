<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use Carbon\CarbonImmutable;

final readonly class ProviderEvent
{
    public function __construct(
        public string $provider,
        public string $eventId,
        public ProviderEventType $type,
        public bool $livemode,
        public ?string $subscriptionRef,
        public ?string $invoiceRef,
        public CarbonImmutable $occurredAt,
    ) {}
}
