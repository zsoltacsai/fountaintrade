<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

final readonly class IncomingVatSummaryData
{
    public function __construct(
        public ?int $vatRateBasisPoints,
        public ?string $vatLabel,
        public int $netMinor,
        public int $vatMinor,
        public int $grossMinor,
    ) {}
}
