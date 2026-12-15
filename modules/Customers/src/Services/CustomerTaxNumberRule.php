<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

use Closure;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Customers\Contracts\CustomerType;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

final class CustomerTaxNumberRule implements DataAwareRule, ValidationRule
{
    private const string DOMESTIC_COUNTRY = 'HU';

    private const string ASCII_PATTERN = '/^[\s\x{00A0}\-\x{2010}-\x{2015}A-Za-z0-9]+$/u';

    private const string GENERIC_PATTERN = '/^[A-Z0-9]{2,32}$/';

    private const string DOMESTIC_PATTERN = '/^\d{11}$/';

    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private readonly CountryRepository $countries) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $key = CustomerInputNormalizer::taxNumberKey($value);

        if ($key === null || preg_match(self::ASCII_PATTERN, $value) !== 1 || preg_match(self::GENERIC_PATTERN, $key) !== 1) {
            $fail(__('customers::customers.validation.tax_number_format'));

            return;
        }

        if (! $this->matchesCountryFormat($key)) {
            $fail(__('customers::customers.validation.tax_number_country'));
        }
    }

    private function matchesCountryFormat(string $key): bool
    {
        $type = $this->data['type'] ?? null;
        $country = $this->data['country_code'] ?? null;
        $country = is_string($country) && $country !== '' ? strtoupper($country) : null;

        if ($type === CustomerType::DomesticCompany->value && ($country === null || $country === self::DOMESTIC_COUNTRY)) {
            $pattern = $this->vatPattern(self::DOMESTIC_COUNTRY);

            return preg_match(self::DOMESTIC_PATTERN, $key) === 1
                || ($pattern !== null && preg_match($pattern, $key) === 1);
        }

        if ($type === CustomerType::EuCompany->value && $country !== null) {
            $pattern = $this->vatPattern($country);

            return $pattern === null || preg_match($pattern, $key) === 1;
        }

        return true;
    }

    private function vatPattern(string $country): ?string
    {
        $format = $this->countries->find($country)->taxIdFormat ?? [];
        $pattern = $format['eu_vat_pattern'] ?? $format['vat_pattern'] ?? null;

        return is_string($pattern) && $pattern !== '' ? '/'.str_replace('/', '\/', $pattern).'/' : null;
    }
}
