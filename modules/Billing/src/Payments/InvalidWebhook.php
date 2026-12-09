<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use RuntimeException;

final class InvalidWebhook extends RuntimeException
{
    public static function rejected(): self
    {
        return new self('The webhook was rejected.');
    }
}
