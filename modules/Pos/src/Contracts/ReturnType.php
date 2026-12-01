<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

enum ReturnType: string
{
    case Partial = 'partial';
    case Storno = 'storno';

    public function label(): string
    {
        return match ($this) {
            self::Partial => __('pos::pos.return_types.partial'),
            self::Storno => __('pos::pos.return_types.storno'),
        };
    }
}
