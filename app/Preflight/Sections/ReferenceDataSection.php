<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Preflight\CheckResult;
use App\Preflight\PreflightSection;
use FountainTrade\Core\Contracts\Countries\CountryRepository;

final readonly class ReferenceDataSection implements PreflightSection
{
    private const string HOME_COUNTRY = 'HU';

    public function __construct(private CountryRepository $countries) {}

    public function name(): string
    {
        return 'reference-data';
    }

    public function results(): array
    {
        return [CheckResult::when(
            $this->countries->find(self::HOME_COUNTRY) !== null,
            'reference-data',
            'The countries and VAT rates reference data is seeded.',
            'The reference data is missing: run ft:reference:seed in the active container.',
        )];
    }
}
