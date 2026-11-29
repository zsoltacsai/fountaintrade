<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

final readonly class TaxpayerData
{
    public function __construct(
        public string $taxNumber,
        public string $legalName,
        public ?string $shortName = null,
        public ?CompanyType $companyType = null,
        public ?VatStatus $vatStatus = null,
        public ?string $groupTaxNumber = null,
        public ?string $euVatNumber = null,
        public string $headquartersCountry = 'HU',
        public ?string $headquartersPostalCode = null,
        public ?string $headquartersCity = null,
        public ?string $headquartersStreetName = null,
        public ?string $headquartersStreetType = null,
        public ?string $headquartersHouseNumber = null,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'tax_number' => $this->taxNumber,
            'legal_name' => $this->legalName,
            'short_name' => $this->shortName,
            'company_type' => $this->companyType?->value,
            'vat_status' => $this->vatStatus?->value,
            'group_tax_number' => $this->groupTaxNumber,
            'eu_vat_number' => $this->euVatNumber,
            'headquarters_country' => $this->headquartersCountry,
            'headquarters_postal_code' => $this->headquartersPostalCode,
            'headquarters_city' => $this->headquartersCity,
            'headquarters_street_name' => $this->headquartersStreetName,
            'headquarters_street_type' => $this->headquartersStreetType,
            'headquarters_house_number' => $this->headquartersHouseNumber,
        ];
    }
}
