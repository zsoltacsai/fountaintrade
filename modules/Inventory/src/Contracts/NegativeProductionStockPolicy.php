<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

interface NegativeProductionStockPolicy
{
    public function allowed(): bool;
}
