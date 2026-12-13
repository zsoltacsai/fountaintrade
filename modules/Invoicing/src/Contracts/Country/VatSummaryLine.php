<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class VatSummaryLine
{
    public function __construct(
        public int $vatRateBasisPoints,
        public ?string $vatRateCode,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
    ) {}
}
