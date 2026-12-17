<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use Carbon\CarbonImmutable;

final readonly class TaxReportClaim
{
    public function __construct(
        public int $reportId,
        public int $tenantId,
        public int $documentId,
        public string $countryCode,
        public TaxReportStep $step,
        public ?string $externalReference,
        public ?CarbonImmutable $firstSentAt,
        public ?CarbonImmutable $lastAttemptAt,
    ) {}
}
