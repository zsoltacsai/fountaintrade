<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Models\Invoice;

final readonly class RecordedProviderResult
{
    public function __construct(public Invoice $invoice, public bool $becameIssued) {}
}
