<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

final class OrderQuantity
{
    public const string MAX = '1000000';

    public static function isValid(string $quantity): bool
    {
        if (preg_match('/^(?:0|[1-9]\d{0,6})(?:\.\d{1,3}0*)?$/', $quantity) !== 1) {
            return false;
        }

        try {
            $value = BigDecimal::of($quantity);
        } catch (MathException) {
            return false;
        }

        return $value->isPositive() && $value->isLessThanOrEqualTo(self::MAX);
    }
}
