<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\LowStockItem;
use FountainTrade\Inventory\Contracts\LowStockMonitor;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Http\Requests\SetStockThresholdRequest;
use FountainTrade\Inventory\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class LowStockController
{
    public function __construct(
        private LowStockMonitor $monitor,
        private ProductCatalog $products,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.view');

        $locations = Location::query()->where('active', true)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $requested = $request->integer('location');
        $location = $requested > 0 ? $locations->firstWhere('id', $requested) : null;
        $location ??= $locations->first();

        $items = $location instanceof Location ? $this->monitor->lowStock($location->id) : [];
        $products = $this->products->findMany(array_map(static fn (LowStockItem $item): int => $item->productId, $items));

        $payload = [
            'locations' => $locations->map(static fn (Location $item): array => ['id' => $item->id, 'name' => $item->name])->values()->all(),
            'location' => $location instanceof Location ? ['id' => $location->id, 'name' => $location->name] : null,
            'items' => array_map(static fn (LowStockItem $item): array => [
                'product_id' => $item->productId,
                'sku' => ($products[$item->productId] ?? null)?->sku,
                'name' => ($products[$item->productId] ?? null)?->name,
                'quantity' => $item->quantity,
                'min_quantity' => $item->minQuantity,
                'shortage' => $item->shortage,
                'average_daily_outflow' => $item->averageDailyOutflow,
                'days_of_cover' => $item->daysOfCover,
            ], $items),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/LowStock', [
            ...$payload,
            'canManage' => Gate::allows('inventory.stock.manage'),
        ]);
    }

    public function update(SetStockThresholdRequest $request, Location $location): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.manage');

        /** @var array{product_sku: string, min_quantity: string|null} $validated */
        $validated = $request->validated();
        $product = $this->products->findBySku($validated['product_sku']);

        if ($product === null) {
            throw ValidationException::withMessages(['product_sku' => __('inventory::inventory.stock.errors.unknown_product')]);
        }

        try {
            $this->monitor->setThreshold($location->id, $product->id, $validated['min_quantity'], self::actorId($request));
        } catch (ProductNotInCatalog) {
            throw ValidationException::withMessages(['product_sku' => __('inventory::inventory.stock.errors.unknown_product')]);
        } catch (InactiveLocation) {
            throw ValidationException::withMessages(['location' => __('inventory::inventory.stock.errors.inactive_location')]);
        } catch (InvalidStockMovement) {
            throw ValidationException::withMessages(['min_quantity' => __('inventory::inventory.low_stock.errors.invalid_minimum')]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'location_id' => $location->id,
                'product_id' => $product->id,
                'min_quantity' => $this->monitor->threshold($location->id, $product->id),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory::inventory.low_stock.saved', ['name' => $product->name])]);

        return redirect()->route('inventory.low-stock.index', ['location' => $location->id]);
    }

    private static function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
