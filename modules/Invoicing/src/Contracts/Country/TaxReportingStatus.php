<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Carbon\CarbonImmutable;

final readonly class TaxReportingStatus
{
    public function __construct(
        public int $invoiceId,
        public string $countryCode,
        public TaxReportingState $state,
        public int $attempts,
        public ?CarbonImmutable $dueAt = null,
        public ?CarbonImmutable $firstSentAt = null,
        public ?CarbonImmutable $acceptedAt = null,
        public ?string $lastOutcomeCode = null,
        public ?string $externalReference = null,
        public bool $retryable = false,
    ) {}
}
