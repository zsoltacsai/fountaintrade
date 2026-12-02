<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use FountainTrade\Core\Contracts\Vat\VatTreatment;

final readonly class InvoiceLineData
{
    public function __construct(
        public int $id,
        public string $description,
        public string $quantity,
        public int $unitPriceNet,
        public int $vatRateBasisPoints,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
        public ?string $unit = null,
        public ?string $vatRateCode = null,
        public VatTreatment $vatTreatment = VatTreatment::Unclassified,
    ) {}
}
