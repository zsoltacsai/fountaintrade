<?php

declare(strict_types=1);

namespace FountainTrade\Core\Countries;

use FountainTrade\Core\Contracts\Countries\CapabilityLevel;
use FountainTrade\Core\Contracts\Countries\CountryData;
use FountainTrade\Core\Contracts\Countries\CountryNotFound;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Models\Country;

final readonly class EloquentCountryRepository implements CountryRepository
{
    public function find(string $code): ?CountryData
    {
        $normalized = strtoupper(trim($code));

        if ($normalized === '') {
            return null;
        }

        $country = Country::query()->find($normalized);

        return $country?->toData();
    }

    public function get(string $code): CountryData
    {
        return $this->find($code) ?? throw CountryNotFound::code($code);
    }

    public function all(): array
    {
        return array_values(
            Country::query()
                ->orderBy('code')
                ->get()
                ->map(static fn (Country $country): CountryData => $country->toData())
                ->all(),
        );
    }

    public function byCapability(CapabilityLevel $level): array
    {
        return array_values(
            Country::query()
                ->where('capability_level', $level->value)
                ->orderBy('code')
                ->get()
                ->map(static fn (Country $country): CountryData => $country->toData())
                ->all(),
        );
    }
}
