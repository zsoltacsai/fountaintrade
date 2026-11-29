<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

interface TaxpayerLookup
{
    public function lookup(string $taxNumber): TaxpayerLookupResult;
}
