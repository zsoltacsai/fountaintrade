<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

use FountainTrade\Ai\Tools\Builtin\GetProduct;
use FountainTrade\Ai\Tools\Builtin\GetStockLevels;
use FountainTrade\Ai\Tools\Builtin\ListLowStock;
use FountainTrade\Ai\Tools\Builtin\ProposeStockAdjustment;
use FountainTrade\Ai\Tools\Builtin\SalesSummary;
use FountainTrade\Ai\Tools\Builtin\SearchCustomers;
use FountainTrade\Ai\Tools\Builtin\SearchProducts;
use FountainTrade\Ai\Tools\Builtin\StockFindings;

final class BuiltInTools
{
    /**
     * @return list<class-string<Tool>>
     */
    public static function all(): array
    {
        return [...self::readers(), ...self::proposers()];
    }

    /**
     * @return list<class-string<Tool>>
     */
    public static function readers(): array
    {
        return [
            SearchProducts::class,
            GetProduct::class,
            GetStockLevels::class,
            ListLowStock::class,
            StockFindings::class,
            SalesSummary::class,
            SearchCustomers::class,
        ];
    }

    /**
     * @return list<class-string<Tool>>
     */
    public static function proposers(): array
    {
        return [
            ProposeStockAdjustment::class,
        ];
    }
}
