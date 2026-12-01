<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfile;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\Core\Models\TenantProfile;

final readonly class EloquentTenantInvoiceProfileDirectory implements TenantInvoiceProfileDirectory
{
    public function __construct(private TenantContext $tenantContext) {}

    public function current(): ?TenantInvoiceProfile
    {
        if ($this->tenantContext->currentTenantId() === null) {
            throw MissingTenantContext::forModel(TenantProfile::class);
        }

        $profile = TenantProfile::query()->first();

        if (! $profile instanceof TenantProfile) {
            return null;
        }

        return new TenantInvoiceProfile(
            legalName: $profile->legal_name,
            shortName: $profile->short_name,
            companyType: $profile->company_type,
            taxNumber: $profile->tax_number,
            groupTaxNumber: $profile->group_tax_number,
            euVatNumber: $profile->eu_vat_number,
            registrationNumber: $profile->registration_number,
            statisticalCode: $profile->statistical_code,
            vatStatus: $profile->vat_status,
            countryCode: $profile->headquarters_country,
            postalCode: $profile->headquarters_postal_code,
            city: $profile->headquarters_city,
            streetName: $profile->headquarters_street_name,
            streetType: $profile->headquarters_street_type,
            houseNumber: $profile->headquarters_house_number,
            state: $profile->headquarters_state,
            mailingAddress: $profile->mailing_address,
            bankName: $profile->bank_name,
            bankAccount: $profile->bank_account,
            iban: $profile->iban,
            swift: $profile->swift,
            defaultPaymentMethod: $profile->default_payment_method,
            defaultPaymentTermsDays: $profile->default_payment_terms_days,
        );
    }
}
