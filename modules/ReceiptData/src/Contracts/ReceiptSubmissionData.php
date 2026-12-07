<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Contracts;

use Carbon\CarbonImmutable;

final readonly class ReceiptSubmissionData
{
    public function __construct(
        public int $id,
        public CarbonImmutable $applicableDate,
        public string $currencyCode,
        public string $serialNumber,
        public NavEnvironment $environment,
        public ReceiptSubmissionStatus $status,
        public int $attempts,
        public int $saleDocumentCount,
        public int $modifyingDocumentCount,
        public int $totalGrossMinor,
        public ?string $navReceiptId,
        public ?string $errorCode,
        public ?CarbonImmutable $nextAttemptAt,
        public ?CarbonImmutable $submittedAt,
    ) {}
}
