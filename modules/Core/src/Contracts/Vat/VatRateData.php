<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Vat;

use Carbon\CarbonImmutable;

final readonly class VatRateData
{
    public function __construct(
        public string $countryCode,
        public string $code,
        public string $nameHu,
        public string $nameEn,
        public int $rateBasisPoints,
        public VatTreatment $treatment,
        public CarbonImmutable $validFrom,
        public ?CarbonImmutable $validTo = null,
    ) {}
}
