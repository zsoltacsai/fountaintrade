<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Controllers;

use App\Models\User;
use FountainTrade\Inventory\Events\LocationCreated;
use FountainTrade\Inventory\Events\LocationDeleted;
use FountainTrade\Inventory\Events\LocationUpdated;
use FountainTrade\Inventory\Http\Requests\StoreLocationRequest;
use FountainTrade\Inventory\Http\Requests\UpdateLocationRequest;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Models\StockMovement;
use FountainTrade\Inventory\Services\LocationQuota;
use FountainTrade\Inventory\Services\LocationReferences;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class LocationController
{
    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('inventory.locations.view');

        $locations = Location::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (Location $location): array => self::serialize($location))
            ->values()
            ->all();

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['locations' => $locations]);
        }

        return Inertia::render('inventory/Locations', [
            'locations' => $locations,
            'canManage' => Gate::allows('inventory.locations.manage'),
        ]);
    }

    public function store(StoreLocationRequest $request, LocationQuota $quota): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.locations.manage');

        /** @var array{code: string, name: string, address_line1?: string|null, address_line2?: string|null, city?: string|null, postal_code?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $create = static fn (): Location => Location::query()->create([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'address_line1' => $validated['address_line1'] ?? null,
            'address_line2' => $validated['address_line2'] ?? null,
            'city' => $validated['city'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'active' => $validated['active'] ?? true,
        ]);

        try {
            $location = ($validated['active'] ?? true) ? $quota->guard($create) : $quota->guardInactive($create);
        } catch (QueryException $exception) {
            self::assertLocationCodeIsFree($exception);
        }

        DB::connection()->afterCommit(static fn () => event(new LocationCreated(
            tenantId: $location->tenant_id,
            locationId: $location->id,
            code: $location->code,
            name: $location->name,
            active: $location->active,
            actorId: self::actorId($request),
            occurredAt: now()->toImmutable(),
        )));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['location' => self::serialize($location)], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory::inventory.locations.created', ['name' => $location->name])]);

        return redirect()->route('inventory.locations.index');
    }

    public function update(UpdateLocationRequest $request, Location $location, LocationQuota $quota): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.locations.manage');

        /** @var array{code: string, name: string, address_line1?: string|null, address_line2?: string|null, city?: string|null, postal_code?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $location->fill([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'address_line1' => $validated['address_line1'] ?? null,
            'address_line2' => $validated['address_line2'] ?? null,
            'city' => $validated['city'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
        ]);

        $activating = ($validated['active'] ?? false) && ! $location->active;

        if (array_key_exists('active', $validated)) {
            $location->active = $validated['active'];
        }

        try {
            $activating ? $quota->guard(static fn (): bool => $location->save(), 'active') : $location->save();
        } catch (QueryException $exception) {
            self::assertLocationCodeIsFree($exception);
        }

        DB::connection()->afterCommit(static fn () => event(new LocationUpdated(
            tenantId: $location->tenant_id,
            locationId: $location->id,
            code: $location->code,
            name: $location->name,
            active: $location->active,
            actorId: self::actorId($request),
            occurredAt: now()->toImmutable(),
        )));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['location' => self::serialize($location)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory::inventory.locations.updated', ['name' => $location->name])]);

        return redirect()->route('inventory.locations.index');
    }

    public function destroy(Request $request, Location $location, LocationReferences $references): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.locations.manage');

        $actorId = self::actorId($request);
        $locationId = $location->id;
        $code = $location->code;
        $name = $location->name;
        $active = $location->active;
        $tenantId = $location->tenant_id;

        try {
            $outcome = DB::connection()->transaction(static function () use ($locationId, $references): string {
                $locked = Location::query()->whereKey($locationId)->lockForUpdate()->firstOrFail();

                if ($locked->active) {
                    return 'active';
                }

                if (StockMovement::query()->where('location_id', $locked->id)->exists() || $references->isReferenced($locked->id)) {
                    return 'in_use';
                }

                $locked->delete();

                return 'deleted';
            });
        } catch (QueryException $exception) {
            if (! self::isIntegrityConstraintViolation($exception)) {
                throw $exception;
            }

            $outcome = 'in_use';
        }

        if ($outcome !== 'deleted') {
            $message = __($outcome === 'active' ? 'inventory::inventory.locations.errors.must_be_inactive' : 'inventory::inventory.locations.errors.has_stock_data');

            if ($request->wantsJson() && ! $request->inertia()) {
                return response()->json(['message' => $message], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back();
        }

        DB::connection()->afterCommit(static fn () => event(new LocationDeleted(
            tenantId: $tenantId,
            locationId: $locationId,
            code: $code,
            name: $name,
            active: $active,
            actorId: $actorId,
            occurredAt: now()->toImmutable(),
        )));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory::inventory.locations.deleted', ['name' => $name])]);

        return redirect()->route('inventory.locations.index');
    }

    /**
     * @return array{id: int, code: string, name: string, address_line1: string|null, address_line2: string|null, city: string|null, postal_code: string|null, active: bool, updated_at: string|null}
     */
    private static function serialize(Location $location): array
    {
        return [
            'id' => $location->id,
            'code' => $location->code,
            'name' => $location->name,
            'address_line1' => $location->address_line1,
            'address_line2' => $location->address_line2,
            'city' => $location->city,
            'postal_code' => $location->postal_code,
            'active' => $location->active,
            'updated_at' => $location->updated_at?->toIso8601String(),
        ];
    }

    private static function isIntegrityConstraintViolation(QueryException $exception): bool
    {
        return str_starts_with((string) $exception->getCode(), '23');
    }

    private static function assertLocationCodeIsFree(QueryException $exception): never
    {
        if (! self::isIntegrityConstraintViolation($exception)) {
            throw $exception;
        }

        throw ValidationException::withMessages([
            'code' => __('inventory::inventory.locations.errors.code_taken'),
        ]);
    }

    private static function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
