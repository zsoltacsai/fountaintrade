<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

enum OfflineFlag: string
{
    case NegativeStock = 'negative_stock';
    case ProductUnknown = 'product_unknown';
    case SequenceGap = 'sequence_gap';
    case CashNotRecorded = 'cash_not_recorded';
}
