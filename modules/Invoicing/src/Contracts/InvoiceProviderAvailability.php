<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

interface InvoiceProviderAvailability
{
    public function isAvailableForCurrentTenant(): bool;
}
