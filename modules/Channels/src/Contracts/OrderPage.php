<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class OrderPage
{
    /**
     * @param  list<OrderSummary>  $items
     */
    public function __construct(public array $items, public int $total, public int $page, public int $perPage) {}
}
