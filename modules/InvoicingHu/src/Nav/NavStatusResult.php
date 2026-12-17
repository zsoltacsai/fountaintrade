<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavStatusResult
{
    /**
     * @param  list<NavProcessingResult>  $results
     */
    public function __construct(
        public NavCallResult $call,
        public array $results = [],
    ) {}
}
