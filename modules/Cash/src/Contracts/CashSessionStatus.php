<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Contracts;

enum CashSessionStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('cash-management::cash.status.open'),
            self::Closed => __('cash-management::cash.status.closed'),
        };
    }
}
