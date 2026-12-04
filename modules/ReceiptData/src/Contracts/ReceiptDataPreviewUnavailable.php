<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Contracts;

use RuntimeException;

final class ReceiptDataPreviewUnavailable extends RuntimeException
{
    public static function unsupportedCurrency(): self
    {
        return new self('Receipt data preview requires a supported currency.');
    }
}
