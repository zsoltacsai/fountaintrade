<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface ReceiptDataSubmissions
{
    /**
     * @throws ReceiptSubmissionBlocked
     * @throws ReceiptDataPreviewUnavailable
     * @throws MissingTenantContext
     */
    public function submit(CarbonImmutable $date, ?int $requestedBy = null, bool $allowOpenDay = false): ReceiptSubmissionData;

    /**
     * @throws ReceiptSubmissionBlocked
     * @throws ReceiptDataPreviewUnavailable
     * @throws MissingTenantContext
     */
    public function retry(int $submissionId, ?int $requestedBy = null): ?ReceiptSubmissionData;

    /**
     * @throws MissingTenantContext
     */
    public function find(int $submissionId): ?ReceiptSubmissionData;

    /**
     * @return list<ReceiptSubmissionData>
     *
     * @throws MissingTenantContext
     */
    public function recent(int $limit = 20): array;
}
