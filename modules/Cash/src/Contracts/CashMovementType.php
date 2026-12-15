<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Contracts;

enum CashMovementType: string
{
    case Sale = 'sale';
    case In = 'in';
    case Out = 'out';

    public function label(): string
    {
        return match ($this) {
            self::Sale => __('cash-management::cash.movement_types.sale'),
            self::In => __('cash-management::cash.movement_types.in'),
            self::Out => __('cash-management::cash.movement_types.out'),
        };
    }
}
