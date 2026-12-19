<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use FountainTrade\Catalog\Contracts\ProductData;

interface ProductChannelStatusSource
{
    /**
     * @param  list<ProductData>  $products
     * @return array<int, list<ProductChannelStatus>>
     */
    public function statusesFor(array $products): array;
}
