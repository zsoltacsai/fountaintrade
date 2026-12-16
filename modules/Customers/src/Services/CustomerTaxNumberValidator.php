<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Customers\Contracts\CustomerType;

final readonly class CustomerTaxNumberValidator
{
    public const string FORMAT = 'customers::customers.validation.tax_number_format';

    public const string COUNTRY = 'customers::customers.validation.tax_number_country';

    public const string CHECK_DIGIT = 'customers::customers.validation.tax_number_check_digit';

    private const string DOMESTIC_COUNTRY = 'HU';

    private const string ASCII_PATTERN = '/^[\s\x{00A0}\-\x{2010}-\x{2015}A-Za-z0-9]+$/u';

    private const string GENERIC_PATTERN = '/^[A-Z0-9]{2,32}$/';

    private const string DOMESTIC_PATTERN = '/^\d{11}$/';

    public function __construct(private CountryRepository $countries) {}

    public function failure(string $taxNumber, mixed $type, mixed $countryCode): ?string
    {
        $key = CustomerInputNormalizer::taxNumberKey($taxNumber);

        if ($key === null || preg_match(self::ASCII_PATTERN, $taxNumber) !== 1 || preg_match(self::GENERIC_PATTERN, $key) !== 1) {
            return self::FORMAT;
        }

        $country = is_string($countryCode) && $countryCode !== '' ? strtoupper($countryCode) : null;
        $typeValue = $type instanceof CustomerType ? $type->value : $type;

        if ($typeValue === CustomerType::DomesticCompany->value && ($country === null || $country === self::DOMESTIC_COUNTRY)) {
            return $this->domesticFailure($key);
        }

        if ($typeValue === CustomerType::EuCompany->value && $country !== null) {
            return $this->euFailure($key, $country);
        }

        return null;
    }

    private function domesticFailure(string $key): ?string
    {
        $pattern = $this->vatPattern(self::DOMESTIC_COUNTRY);

        if (preg_match(self::DOMESTIC_PATTERN, $key) !== 1 && ($pattern === null || preg_match($pattern, $key) !== 1)) {
            return self::COUNTRY;
        }

        return $this->checkDigitFailure($key);
    }

    private function euFailure(string $key, string $country): ?string
    {
        $pattern = $this->vatPattern($country);

        if ($pattern !== null && preg_match($pattern, $key) !== 1) {
            return self::COUNTRY;
        }

        return $country === self::DOMESTIC_COUNTRY ? $this->checkDigitFailure($key) : null;
    }

    private function checkDigitFailure(string $key): ?string
    {
        $registryNumber = HungarianRegistryNumber::fromTaxNumberKey($key);

        return $registryNumber !== null && ! HungarianRegistryNumber::isValid($registryNumber) ? self::CHECK_DIGIT : null;
    }

    private function vatPattern(string $country): ?string
    {
        $format = $this->countries->find($country)->taxIdFormat ?? [];
        $pattern = $format['eu_vat_pattern'] ?? $format['vat_pattern'] ?? null;

        return is_string($pattern) && $pattern !== '' ? '/'.str_replace('/', '\/', $pattern).'/' : null;
    }
}
