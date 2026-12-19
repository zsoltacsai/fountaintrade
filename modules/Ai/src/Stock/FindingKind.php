<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Stock;

enum FindingKind: string
{
    case NegativeStock = 'negative_stock';
    case WentNegative = 'went_negative';
    case JumpingStock = 'jumping_stock';
    case SoonOutOfStock = 'soon_out_of_stock';
    case FastDepletion = 'fast_depletion';
    case ReorderSuggestion = 'reorder_suggestion';
    case DeadStock = 'dead_stock';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $kind): string => $kind->value, self::cases());
    }
}
