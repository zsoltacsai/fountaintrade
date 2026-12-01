<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

interface TenantInvoiceProfileDirectory
{
    public function current(): ?TenantInvoiceProfile;
}
