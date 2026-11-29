<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Entitlements;

use RuntimeException;

final class AddonNotFound extends RuntimeException
{
    public static function slug(string $slug): self
    {
        return new self(sprintf('Unknown subscription addon [%s].', $slug));
    }
}
