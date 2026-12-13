<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Inventory\Models\Location;
use Illuminate\Validation\ValidationException;

final readonly class LocationQuota
{
    public function __construct(private Entitlements $entitlements) {}

    public function assertRoomToActivate(Location $location, string $field = 'active'): void
    {
        if ($location->active) {
            return;
        }

        $this->assertRoomForOne($field);
    }

    public function assertRoomForOne(string $field = 'code'): void
    {
        if (! $this->entitlements->hasPlan()) {
            return;
        }

        $limit = $this->entitlements->limit('locations');

        if ($limit !== null && Location::query()->where('active', true)->count() + 1 > $limit) {
            throw ValidationException::withMessages([$field => __('inventory::inventory.locations.errors.limit_exceeded')]);
        }
    }
}
