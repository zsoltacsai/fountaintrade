<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Privacy;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Invoicing\Models\Invoice;

final readonly class InvoiceCustomerReferenceGuard implements ImportRevertGuard
{
    public function __construct(private CustomerDirectory $customers) {}

    public function isReferenced(string $target, int $entityId): bool
    {
        if ($target !== 'customers') {
            return false;
        }

        $taxNumber = $this->customers->find($entityId)?->taxNumber;

        if ($taxNumber === null || $taxNumber === '') {
            return false;
        }

        return Invoice::query()->where('buyer_tax_number', $taxNumber)->exists();
    }
}
