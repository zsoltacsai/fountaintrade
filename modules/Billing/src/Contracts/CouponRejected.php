<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

use RuntimeException;

final class CouponRejected extends RuntimeException
{
    public static function uniform(): self
    {
        return new self('The code cannot be redeemed.');
    }
}
