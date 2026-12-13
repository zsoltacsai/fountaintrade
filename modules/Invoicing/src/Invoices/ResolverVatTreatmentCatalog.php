<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use DateTimeInterface;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\Country\VatTreatmentCatalog;
use FountainTrade\Invoicing\Contracts\Country\VatTreatmentEntry;

final readonly class ResolverVatTreatmentCatalog implements VatTreatmentCatalog
{
    public function __construct(
        private VatRateResolver $rates,
        private InvoiceCountryProfileRegistry $profiles,
    ) {}

    /**
     * @return list<VatTreatmentEntry>
     */
    public function entriesFor(string $countryCode, ?DateTimeInterface $date = null): array
    {
        $countryCode = mb_strtoupper($countryCode);
        $profile = $this->profiles->find($countryCode);

        if ($profile === null) {
            return [];
        }

        $entries = [];

        foreach ($this->rates->forCountry($countryCode, $date) as $rate) {
            if (in_array($rate->code, $profile->vatCodes(), true)) {
                $entries[] = $this->entry($rate);
            }
        }

        return $entries;
    }

    public function violationFor(string $countryCode, int $rateBasisPoints, ?string $code, ?DateTimeInterface $date = null): ?string
    {
        if ($this->profiles->find($countryCode) === null) {
            return 'no_country_profile';
        }

        if ($code === null || $code === '') {
            return 'vat_code_required';
        }

        foreach ($this->entriesFor($countryCode, $date) as $entry) {
            if ($entry->code === $code) {
                return $entry->rateBasisPoints === $rateBasisPoints ? null : 'vat_rate_mismatch';
            }
        }

        return 'unknown_vat_code';
    }

    private function entry(VatRateData $rate): VatTreatmentEntry
    {
        return new VatTreatmentEntry($rate->code, $rate->rateBasisPoints, $rate->treatment);
    }
}
