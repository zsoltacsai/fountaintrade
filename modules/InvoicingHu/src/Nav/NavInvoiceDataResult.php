<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use SensitiveParameter;

final readonly class NavInvoiceDataResult
{
    public function __construct(
        public NavCallResult $call,
        #[SensitiveParameter] public ?string $xml = null,
    ) {}
}
