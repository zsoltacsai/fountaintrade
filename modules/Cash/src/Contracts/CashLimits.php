<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Contracts;

final class CashLimits
{
    public const int MAX_MINOR_AMOUNT = 2_000_000_000;

    public const int MAX_OPERATION_KEY_LENGTH = 64;
}
