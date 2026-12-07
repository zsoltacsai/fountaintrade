<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

final readonly class PosCashRounding
{
    public static function confirmed(): bool
    {
        return config('receipt-data.pos_cash_rounding_ready') === true;
    }
}
