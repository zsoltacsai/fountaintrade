<?php

declare(strict_types=1);

namespace App\Modules;

use RuntimeException;

final class InvalidModuleManifest extends RuntimeException
{
    public static function at(string $path, string $reason): self
    {
        return new self(sprintf('Invalid module manifest [%s]: %s', $path, $reason));
    }
}
