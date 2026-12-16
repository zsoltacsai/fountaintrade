<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use RuntimeException;

final class OrderStockShortage extends RuntimeException
{
    /**
     * @param  list<OrderShortage>  $shortages
     */
    public function __construct(public readonly array $shortages)
    {
        parent::__construct('The stock does not cover the order.');
    }
}
