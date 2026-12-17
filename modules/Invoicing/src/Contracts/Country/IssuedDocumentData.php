<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use Carbon\CarbonImmutable;

final readonly class IssuedDocumentData
{
    public function __construct(
        public DocumentDraft $document,
        public string $documentNumber,
        public CarbonImmutable $issuedAt,
        public string $profileVersion,
        public string $payloadSha256,
        public ?string $originalDocumentNumber = null,
        public ?string $pdfSha256 = null,
        public ?string $pdfSha3512 = null,
        public ?DocumentCorrection $correction = null,
    ) {}
}
