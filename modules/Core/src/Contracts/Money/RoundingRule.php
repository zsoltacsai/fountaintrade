<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Money;

use Brick\Math\RoundingMode as BrickRoundingMode;

enum RoundingRule: string
{
    case HalfUp = 'half_up';
    case HalfEven = 'half_even';
    case Down = 'down';
    case Up = 'up';
    case Ceiling = 'ceiling';
    case Floor = 'floor';
    case Unnecessary = 'unnecessary';
    case Cash5 = 'cash_5';
    case Ending90 = 'ending_90';

    public function toBrickRoundingMode(): BrickRoundingMode
    {
        return match ($this) {
            self::HalfUp, self::Cash5, self::Ending90 => BrickRoundingMode::HalfUp,
            self::HalfEven => BrickRoundingMode::HalfEven,
            self::Down => BrickRoundingMode::Down,
            self::Up => BrickRoundingMode::Up,
            self::Ceiling => BrickRoundingMode::Ceiling,
            self::Floor => BrickRoundingMode::Floor,
            self::Unnecessary => BrickRoundingMode::Unnecessary,
        };
    }
}
