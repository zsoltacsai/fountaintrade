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
            self::Open => __('cash::cash.status.open'),
            self::Closed => __('cash::cash.status.closed'),
        };
    }
}
