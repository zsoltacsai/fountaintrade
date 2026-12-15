<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Contracts;

interface LocationReferenceGuard
{
    public const string TAG = 'inventory.location.reference_guards';

    /**
     * @return list<string>
     */
    public function references(): array;

    public function isReferenced(int $locationId): bool;
}
