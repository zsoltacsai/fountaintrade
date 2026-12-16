<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavTokenResult
{
    public function __construct(
        public NavCallResult $call,
        public ?NavExchangeToken $token = null,
    ) {}
}
