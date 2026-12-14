<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

interface InvoiceProviderRegistry
{
    /**
     * @return list<string>
     */
    public function availableCodes(): array;

    public function availableForTenant(InvoiceProvider $provider): bool;

    public function find(string $code): ?InvoiceProvider;
}
