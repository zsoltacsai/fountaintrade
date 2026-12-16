<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Inventory\Contracts\NegativeProductionStockPolicy;

final readonly class DenyNegativeProductionStock implements NegativeProductionStockPolicy
{
    public function allowed(): bool
    {
        return false;
    }
}
