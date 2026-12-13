<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Entitlements;

use RuntimeException;

final class AddonNotEligible extends RuntimeException
{
    public static function for(string $addon, string $plan): self
    {
        return new self(sprintf('The addon [%s] cannot be added to the plan [%s].', $addon, $plan));
    }
}
