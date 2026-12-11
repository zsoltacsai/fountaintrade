<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use Carbon\CarbonImmutable;

final readonly class ProviderInvoiceState
{
    public function __construct(
        public string $ref,
        public bool $livemode,
        public string $currency,
        public int $grossMinor,
        public int $taxMinor,
        public ?CarbonImmutable $periodStart,
        public ?CarbonImmutable $periodEnd,
        public ?CarbonImmutable $paidAt,
        public ?string $reason,
        public ?int $totalMinor = null,
    ) {}
}
