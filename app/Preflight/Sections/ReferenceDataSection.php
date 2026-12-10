<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Preflight\CheckResult;
use App\Preflight\PreflightSection;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;

final readonly class ReferenceDataSection implements PreflightSection
{
    private const string HOME_COUNTRY = 'HU';

    private const string HOME_STANDARD_RATE = 'standard';

    public function __construct(private CountryRepository $countries, private VatRateResolver $rates) {}

    public function name(): string
    {
        return 'reference-data';
    }

    public function results(): array
    {
        $seeded = $this->countries->find(self::HOME_COUNTRY) !== null
            && $this->rates->find(self::HOME_COUNTRY, self::HOME_STANDARD_RATE) !== null;

        return [CheckResult::when(
            $seeded,
            'reference-data',
            'The countries and VAT rates reference data is seeded.',
            'The reference data is missing (country or the HU standard VAT rate): run ft:reference:seed in the active container.',
        )];
    }
}
