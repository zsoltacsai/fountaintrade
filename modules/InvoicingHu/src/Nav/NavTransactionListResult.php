<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavTransactionListResult
{
    /**
     * @param  list<NavListedTransaction>  $transactions
     */
    public function __construct(
        public NavCallResult $call,
        public array $transactions = [],
        public int $currentPage = 1,
        public int $availablePages = 1,
    ) {}
}
