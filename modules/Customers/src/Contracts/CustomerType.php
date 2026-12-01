<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Contracts;

enum CustomerType: string
{
    case PrivatePerson = 'private_person';
    case DomesticCompany = 'domestic_company';
    case EuCompany = 'eu_company';
    case ThirdCountryCompany = 'third_country_company';

    public function isCompany(): bool
    {
        return $this !== self::PrivatePerson;
    }

    public function label(): string
    {
        return match ($this) {
            self::PrivatePerson => __('customers::customers.types.private_person'),
            self::DomesticCompany => __('customers::customers.types.domestic_company'),
            self::EuCompany => __('customers::customers.types.eu_company'),
            self::ThirdCountryCompany => __('customers::customers.types.third_country_company'),
        };
    }
}
