<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use DateTimeInterface;

interface VatTreatmentCatalog
{
    /**
     * @return list<VatTreatmentEntry>
     */
    public function entriesFor(string $countryCode, ?DateTimeInterface $date = null): array;

    public function violationFor(string $countryCode, int $rateBasisPoints, ?string $code, ?DateTimeInterface $date = null): ?string;
}
