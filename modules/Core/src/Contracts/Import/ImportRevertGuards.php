<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

use Illuminate\Contracts\Container\Container;

final readonly class ImportRevertGuards
{
    public function __construct(private Container $container) {}

    public function isReferenced(string $target, int $entityId): bool
    {
        foreach ($this->container->tagged(ImportRevertGuard::TAG) as $guard) {
            if ($guard instanceof ImportRevertGuard && $guard->isReferenced($target, $entityId)) {
                return true;
            }
        }

        return false;
    }
}
