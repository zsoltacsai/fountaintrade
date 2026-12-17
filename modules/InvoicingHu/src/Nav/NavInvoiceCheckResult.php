<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavInvoiceCheckResult
{
    public function __construct(
        public NavCallResult $call,
        public ?bool $exists = null,
    ) {}
}
