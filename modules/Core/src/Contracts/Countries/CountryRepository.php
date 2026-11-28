<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Countries;

interface CountryRepository
{
    public function find(string $code): ?CountryData;

    public function get(string $code): CountryData;

    /**
     * @return list<CountryData>
     */
    public function all(): array;

    /**
     * @return list<CountryData>
     */
    public function byCapability(CapabilityLevel $level): array;
}
