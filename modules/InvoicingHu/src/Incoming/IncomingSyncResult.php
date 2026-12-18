<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

final readonly class IncomingSyncResult
{
    public function __construct(
        public string $runId,
        public int $windows,
        public int $failedWindows,
        public int $stored,
        public int $updated,
        public int $failedInvoices,
        public ?string $stoppedBecause,
    ) {}

    public function complete(): bool
    {
        return $this->failedWindows === 0 && $this->failedInvoices === 0 && $this->stoppedBecause === null;
    }
}
