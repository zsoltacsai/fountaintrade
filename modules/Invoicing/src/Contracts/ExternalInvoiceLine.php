<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

final readonly class ExternalInvoiceLine
{
    public function __construct(
        public string $description,
        public string $quantity,
        public string $unitPrice,
        public int $vatRateBasisPoints,
        public ?string $unit = null,
        public ?string $vatRateCode = null,
    ) {}
}
