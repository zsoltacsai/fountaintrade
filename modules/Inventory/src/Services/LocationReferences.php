<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Inventory\Contracts\LocationReferenceGuard;
use Illuminate\Contracts\Container\Container;

final readonly class LocationReferences
{
    public function __construct(private Container $container) {}

    public function isReferenced(int $locationId): bool
    {
        foreach ($this->container->tagged(LocationReferenceGuard::TAG) as $guard) {
            if ($guard instanceof LocationReferenceGuard && $guard->isReferenced($locationId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function declared(): array
    {
        $declared = [];

        foreach ($this->container->tagged(LocationReferenceGuard::TAG) as $guard) {
            if ($guard instanceof LocationReferenceGuard) {
                array_push($declared, ...$guard->references());
            }
        }

        return array_values(array_unique($declared));
    }
}
