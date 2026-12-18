<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Contracts;

final readonly class OwnOperationsReport
{
    /**
     * @param  list<OwnTenantQueue>  $tenants
     */
    public function __construct(
        public int $windowHours,
        public int $pending,
        public int $rejected,
        public int $halted,
        public ?int $oldestPendingAgeSeconds,
        public array $tenants,
        public int $pendingPdfs,
        public ?int $oldestPendingPdfAgeSeconds,
        public DurationSummary $issueToAccepted,
        public DurationSummary $pdfCompletion,
        public int $blockedTenants,
    ) {}
}
