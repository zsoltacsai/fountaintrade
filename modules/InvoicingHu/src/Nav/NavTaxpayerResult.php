<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavTaxpayerResult
{
    public function __construct(
        public NavCallResult $call,
        public ?bool $valid = null,
        public ?string $name = null,
    ) {}
}
