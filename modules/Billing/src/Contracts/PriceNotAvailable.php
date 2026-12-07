<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Contracts;

use RuntimeException;

final class PriceNotAvailable extends RuntimeException
{
    public static function for(string $itemType, string $slug, string $currency, BillingCycle $cycle): self
    {
        return new self(sprintf('No price for the %s [%s] in [%s] with the [%s] cycle.', $itemType, $slug, $currency, $cycle->value));
    }

    public static function noActiveVersion(): self
    {
        return new self('There is no active price list.');
    }

    public static function notSelectable(string $slug): self
    {
        return new self(sprintf('The plan [%s] cannot be selected.', $slug));
    }
}
