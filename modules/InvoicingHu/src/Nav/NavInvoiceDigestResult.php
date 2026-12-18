<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavInvoiceDigestResult
{
    /**
     * @param  list<NavInvoiceDigest>  $digests
     */
    public function __construct(
        public NavCallResult $call,
        public array $digests = [],
        public int $currentPage = 1,
        public int $availablePages = 1,
    ) {}
}
