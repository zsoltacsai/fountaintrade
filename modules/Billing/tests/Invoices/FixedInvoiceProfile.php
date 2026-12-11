<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Invoices;

use FountainTrade\Core\Contracts\Tenancy\CompanyType;
use FountainTrade\Core\Contracts\Tenancy\PaymentMethod;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfile;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\Core\Contracts\Tenancy\VatStatus;

final readonly class FixedInvoiceProfile implements TenantInvoiceProfileDirectory
{
    public function __construct(private string $country, private ?string $euVatNumber) {}

    public function current(): TenantInvoiceProfile
    {
        return new TenantInvoiceProfile('Fixed Kft.', null, CompanyType::Company, null, null, $this->euVatNumber, null, null, VatStatus::General, $this->country, '1000', 'City', 'Main', null, '1', null, null, null, null, null, null, PaymentMethod::Transfer, 8);
    }
}
