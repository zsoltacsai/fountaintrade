<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Features;

use InvalidArgumentException;

final class FeatureChangeRefused extends InvalidArgumentException
{
    public static function because(string $flag, string $message): self
    {
        return new self(sprintf('Feature flag [%s] cannot be turned off: %s', $flag, $message));
    }
}
