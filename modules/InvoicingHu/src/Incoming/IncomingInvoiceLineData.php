<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

final readonly class IncomingInvoiceLineData
{
    public function __construct(
        public int $lineNumber,
        public string $description,
        public ?string $quantity,
        public ?string $unit,
        public ?int $vatRateBasisPoints,
        public ?string $vatLabel,
        public int $netMinor,
        public int $vatMinor,
        public int $grossMinor,
    ) {}
}
