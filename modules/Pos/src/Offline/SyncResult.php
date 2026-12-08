<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

use FountainTrade\Pos\Models\OfflineConflict;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleReturn;

final readonly class SyncResult
{
    public function __construct(
        public SyncOutcome $outcome,
        public ?Sale $sale = null,
        public ?SaleReturn $saleReturn = null,
        public ?OfflineConflict $conflict = null,
    ) {}
}
