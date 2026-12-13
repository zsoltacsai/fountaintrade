<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

final readonly class StoredPdf
{
    public function __construct(
        public int $invoiceId,
        public string $sha256,
        public int $bytes,
    ) {}
}
