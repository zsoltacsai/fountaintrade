<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

final readonly class TenantInvoiceProfile
{
    public function __construct(
        public string $legalName,
        public ?string $shortName,
        public CompanyType $companyType,
        public ?string $taxNumber,
        public ?string $groupTaxNumber,
        public ?string $euVatNumber,
        public ?string $registrationNumber,
        public ?string $statisticalCode,
        public VatStatus $vatStatus,
        public string $countryCode,
        public string $postalCode,
        public string $city,
        public string $streetName,
        public ?string $streetType,
        public ?string $houseNumber,
        public ?string $state,
        public ?string $mailingAddress,
        public ?string $bankName,
        public ?string $bankAccount,
        public ?string $iban,
        public ?string $swift,
        public PaymentMethod $defaultPaymentMethod,
        public int $defaultPaymentTermsDays,
    ) {}
}
