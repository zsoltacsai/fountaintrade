<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Invoices;

use Carbon\CarbonImmutable;

final readonly class InvoiceRequest
{
    public function __construct(
        public string $operationKey,
        public int $tenantId,
        public string $planSlug,
        public string $currency,
        public int $netMinor,
        public int $taxMinor,
        public int $grossMinor,
        public TaxTreatment $taxTreatment,
        public int $taxRateBasisPoints,
        public ?CarbonImmutable $periodStart,
        public ?CarbonImmutable $periodEnd,
        public ?CarbonImmutable $paidAt,
    ) {}
}
