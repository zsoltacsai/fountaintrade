<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Inventory\Events\LocationCreated;
use FountainTrade\Inventory\Models\Location;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class LocationCreator
{
    public function __construct(private LocationQuota $quota) {}

    /**
     * @param  array{code: string, name: string, address_line1?: string|null, address_line2?: string|null, city?: string|null, postal_code?: string|null, active?: bool}  $attributes
     *
     * @throws ValidationException
     */
    public function create(array $attributes, ?int $actorId): Location
    {
        $active = $attributes['active'] ?? true;

        $create = static fn (): Location => Location::query()->create([
            'code' => $attributes['code'],
            'name' => $attributes['name'],
            'address_line1' => $attributes['address_line1'] ?? null,
            'address_line2' => $attributes['address_line2'] ?? null,
            'city' => $attributes['city'] ?? null,
            'postal_code' => $attributes['postal_code'] ?? null,
            'active' => $active,
        ]);

        try {
            $location = $active ? $this->quota->guard($create) : $this->quota->guardInactive($create);
        } catch (QueryException $exception) {
            if (! str_starts_with((string) $exception->getCode(), '23')) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'code' => __('inventory::inventory.locations.errors.code_taken'),
            ]);
        }

        DB::connection()->afterCommit(static fn () => event(new LocationCreated(
            tenantId: $location->tenant_id,
            locationId: $location->id,
            code: $location->code,
            name: $location->name,
            active: $location->active,
            actorId: $actorId,
            occurredAt: now()->toImmutable(),
        )));

        return $location;
    }
}
