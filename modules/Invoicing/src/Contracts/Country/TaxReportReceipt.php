<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Carbon\CarbonImmutable;

final readonly class TaxReportReceipt
{
    public function __construct(
        public string $reference,
        public CarbonImmutable $sentAt,
    ) {}
}
