<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Vat;

use DateTimeInterface;

interface VatRateResolver
{
    public function find(string $countryCode, string $rateCode, ?DateTimeInterface $date = null): ?VatRateData;

    public function resolve(string $countryCode, string $rateCode, ?DateTimeInterface $date = null): VatRateData;

    /**
     * @return list<VatRateData>
     */
    public function forCountry(string $countryCode, ?DateTimeInterface $date = null): array;
}
