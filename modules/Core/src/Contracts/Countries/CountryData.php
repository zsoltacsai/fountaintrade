<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Countries;

final readonly class CountryData
{
    /**
     * @param  array<string, mixed>  $taxIdFormat
     * @param  array<string, mixed>  $addressFormat
     */
    public function __construct(
        public string $code,
        public string $nameHu,
        public string $nameEn,
        public string $defaultCurrency,
        public string $defaultLocale,
        public string $defaultTimezone,
        public CapabilityLevel $capabilityLevel,
        public array $taxIdFormat = [],
        public array $addressFormat = [],
    ) {}
}
