<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use FountainTrade\Invoicing\Contracts\InvoiceLineData;

final readonly class CorrectionLine
{
    public function __construct(
        public int $number,
        public int $referenceNumber,
        public CorrectionLineOperation $operation,
        public InvoiceLineData $line,
    ) {}
}
