<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfile;

final readonly class InvoiceSellerSnapshot
{
    public function __construct(
        public string $legalName,
        public ?string $shortName,
        public string $companyType,
        public ?string $taxNumber,
        public ?string $groupTaxNumber,
        public ?string $euVatNumber,
        public ?string $registrationNumber,
        public ?string $statisticalCode,
        public string $vatStatus,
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
        public string $defaultPaymentMethod,
        public int $defaultPaymentTermsDays,
    ) {}

    public static function fromTenantProfile(TenantInvoiceProfile $profile): self
    {
        return new self(
            legalName: $profile->legalName,
            shortName: $profile->shortName,
            companyType: $profile->companyType->value,
            taxNumber: $profile->taxNumber,
            groupTaxNumber: $profile->groupTaxNumber,
            euVatNumber: $profile->euVatNumber,
            registrationNumber: $profile->registrationNumber,
            statisticalCode: $profile->statisticalCode,
            vatStatus: $profile->vatStatus->value,
            countryCode: $profile->countryCode,
            postalCode: $profile->postalCode,
            city: $profile->city,
            streetName: $profile->streetName,
            streetType: $profile->streetType,
            houseNumber: $profile->houseNumber,
            state: $profile->state,
            mailingAddress: $profile->mailingAddress,
            bankName: $profile->bankName,
            bankAccount: $profile->bankAccount,
            iban: $profile->iban,
            swift: $profile->swift,
            defaultPaymentMethod: $profile->defaultPaymentMethod->value,
            defaultPaymentTermsDays: $profile->defaultPaymentTermsDays,
        );
    }

    /**
     * @param  array<string, string|int|null>  $snapshot
     */
    public static function fromArray(array $snapshot): self
    {
        return new self(
            legalName: (string) $snapshot['legalName'],
            shortName: $snapshot['shortName'] === null ? null : (string) $snapshot['shortName'],
            companyType: (string) $snapshot['companyType'],
            taxNumber: $snapshot['taxNumber'] === null ? null : (string) $snapshot['taxNumber'],
            groupTaxNumber: $snapshot['groupTaxNumber'] === null ? null : (string) $snapshot['groupTaxNumber'],
            euVatNumber: $snapshot['euVatNumber'] === null ? null : (string) $snapshot['euVatNumber'],
            registrationNumber: $snapshot['registrationNumber'] === null ? null : (string) $snapshot['registrationNumber'],
            statisticalCode: $snapshot['statisticalCode'] === null ? null : (string) $snapshot['statisticalCode'],
            vatStatus: (string) $snapshot['vatStatus'],
            countryCode: (string) $snapshot['countryCode'],
            postalCode: (string) $snapshot['postalCode'],
            city: (string) $snapshot['city'],
            streetName: (string) $snapshot['streetName'],
            streetType: $snapshot['streetType'] === null ? null : (string) $snapshot['streetType'],
            houseNumber: $snapshot['houseNumber'] === null ? null : (string) $snapshot['houseNumber'],
            state: $snapshot['state'] === null ? null : (string) $snapshot['state'],
            mailingAddress: $snapshot['mailingAddress'] === null ? null : (string) $snapshot['mailingAddress'],
            bankName: $snapshot['bankName'] === null ? null : (string) $snapshot['bankName'],
            bankAccount: $snapshot['bankAccount'] === null ? null : (string) $snapshot['bankAccount'],
            iban: $snapshot['iban'] === null ? null : (string) $snapshot['iban'],
            swift: $snapshot['swift'] === null ? null : (string) $snapshot['swift'],
            defaultPaymentMethod: (string) $snapshot['defaultPaymentMethod'],
            defaultPaymentTermsDays: (int) $snapshot['defaultPaymentTermsDays'],
        );
    }
}
