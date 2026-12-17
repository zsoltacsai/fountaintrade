<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavTransactionResult
{
    public function __construct(
        public NavCallResult $call,
        public ?string $transactionId = null,
    ) {}
}
