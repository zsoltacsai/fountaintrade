<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Inventory\Contracts\LocationData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Models\Location;

final readonly class EloquentLocationDirectory implements LocationDirectory
{
    public function find(int|string $id): ?LocationData
    {
        return Location::query()->find($id)?->toData();
    }

    public function all(): array
    {
        return array_values(Location::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (Location $location): LocationData => $location->toData())
            ->all());
    }
}
