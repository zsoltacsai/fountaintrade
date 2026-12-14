<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Fakes;

use FountainTrade\Invoicing\Contracts\InvoicePdfStore;
use FountainTrade\Invoicing\Contracts\StoredPdf;
use RuntimeException;

final class FlakyPdfStore implements InvoicePdfStore
{
    public int $calls = 0;

    public function __construct(
        private readonly InvoicePdfStore $inner,
        private int $failures,
        private readonly bool $failAfterStoring,
    ) {}

    public function store(int $invoiceId, string $bytes): StoredPdf
    {
        $this->calls++;

        if ($this->failures > 0) {
            $this->failures--;

            if ($this->failAfterStoring) {
                $this->inner->store($invoiceId, $bytes);
            }

            throw new RuntimeException('object store answer lost');
        }

        return $this->inner->store($invoiceId, $bytes);
    }

    public function contents(int $invoiceId): ?string
    {
        return $this->inner->contents($invoiceId);
    }
}
