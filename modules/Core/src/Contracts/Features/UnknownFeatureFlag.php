<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Features;

use InvalidArgumentException;

final class UnknownFeatureFlag extends InvalidArgumentException
{
    public static function named(string $flag): self
    {
        return new self(sprintf('Feature flag [%s] is not defined in any module.json.', $flag));
    }
}
