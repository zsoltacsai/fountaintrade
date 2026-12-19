<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

use FountainTrade\Ai\Tools\Builtin\GetProduct;
use FountainTrade\Ai\Tools\Builtin\GetStockLevels;
use FountainTrade\Ai\Tools\Builtin\ListLowStock;
use FountainTrade\Ai\Tools\Builtin\SalesSummary;
use FountainTrade\Ai\Tools\Builtin\SearchCustomers;
use FountainTrade\Ai\Tools\Builtin\SearchProducts;

final class BuiltInTools
{
    /**
     * @return list<class-string<Tool>>
     */
    public static function all(): array
    {
        return [
            SearchProducts::class,
            GetProduct::class,
            GetStockLevels::class,
            ListLowStock::class,
            SalesSummary::class,
            SearchCustomers::class,
        ];
    }
}
