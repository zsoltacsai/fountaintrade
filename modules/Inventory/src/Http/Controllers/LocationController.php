<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Inventory\Events\LocationCreated;
use FountainTrade\Inventory\Events\LocationDeleted;
use FountainTrade\Inventory\Events\LocationUpdated;
use FountainTrade\Inventory\Http\Requests\StoreLocationRequest;
use FountainTrade\Inventory\Http\Requests\UpdateLocationRequest;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class LocationController
{
    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('catalog.products.view');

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
            'canManage' => Gate::allows('catalog.products.manage'),
        ]);
    }

    public function store(StoreLocationRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        /** @var array{code: string, name: string, address_line1?: string|null, address_line2?: string|null, city?: string|null, postal_code?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $location = Location::query()->create([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'address_line1' => $validated['address_line1'] ?? null,
            'address_line2' => $validated['address_line2'] ?? null,
            'city' => $validated['city'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'active' => $validated['active'] ?? true,
        ]);

        event(new LocationCreated(
            tenantId: $this->tenantId(),
            locationId: $location->id,
            code: $location->code,
            name: $location->name,
            active: $location->active,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['location' => self::serialize($location)], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory::inventory.locations.created', ['name' => $location->name])]);

        return redirect()->route('inventory.locations.index');
    }

    public function update(UpdateLocationRequest $request, Location $location): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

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

        if (array_key_exists('active', $validated)) {
            $location->active = $validated['active'];
        }

        $location->save();

        event(new LocationUpdated(
            tenantId: $this->tenantId(),
            locationId: $location->id,
            code: $location->code,
            name: $location->name,
            active: $location->active,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['location' => self::serialize($location)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory::inventory.locations.updated', ['name' => $location->name])]);

        return redirect()->route('inventory.locations.index');
    }

    public function destroy(Request $request, Location $location): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        if (StockMovement::query()->where('location_id', $location->id)->exists()) {
            if ($request->wantsJson() && ! $request->inertia()) {
                return response()->json(['message' => __('inventory::inventory.locations.errors.has_movements')], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => __('inventory::inventory.locations.errors.has_movements')]);

            return back();
        }

        $locationId = $location->id;
        $code = $location->code;
        $name = $location->name;
        $active = $location->active;

        $location->delete();

        event(new LocationDeleted(
            tenantId: $this->tenantId(),
            locationId: $locationId,
            code: $code,
            name: $name,
            active: $active,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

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

    private function tenantId(): int
    {
        return (int) (app(TenantContext::class)->currentTenantId() ?? 0);
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
