<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavListedTransaction
{
    public function __construct(
        public string $transactionId,
        public string $requestStatus,
        public int $itemCount,
    ) {}
}
