<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

interface InvoiceCountryProfileRegistry
{
    public function find(string $countryCode): ?InvoiceCountryProfile;

    /**
     * @return list<InvoiceCountryProfile>
     */
    public function all(): array;
}
