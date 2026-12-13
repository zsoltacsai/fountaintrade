<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Support;

use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomOutput;

final class ByProductQuantity
{
    public static function cumulativeMillis(BomOutput $output, Bom $bom, int $cumulativeGoodMillis): int
    {
        return (int) bcdiv(bcmul((string) Quantity::toMillis($output->quantity), (string) $cumulativeGoodMillis), (string) Quantity::toMillis($bom->output_quantity), 0);
    }
}
