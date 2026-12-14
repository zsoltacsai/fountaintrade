<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

use Carbon\CarbonImmutable;

final readonly class PdfRenderRequest
{
    public function __construct(
        public string $html,
        public string $title,
        public CarbonImmutable $createdAt,
        public string $pageLabel,
    ) {}
}
