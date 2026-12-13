<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use FountainTrade\Core\Contracts\Vat\VatTreatment;

final readonly class VatTreatmentEntry
{
    public function __construct(
        public string $code,
        public int $rateBasisPoints,
        public VatTreatment $treatment,
    ) {}
}
