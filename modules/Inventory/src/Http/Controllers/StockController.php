<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Inventory\Http\Requests\RecordStockMovementRequest;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Models\StockLevel;
use FountainTrade\Inventory\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class StockController
{
    public function __construct(
        private StockLedger $ledger,
        private ProductCatalog $products,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.view');

        $locations = Location::query()
            ->where('active', true)
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'active']);

        $requested = $request->integer('location');
        $location = $requested > 0
            ? Location::query()->where('active', true)->find($requested)
            : null;
        $location ??= $locations->first();

        $levels = [];
        $movements = [];
        $resolved = [];

        if ($location instanceof Location) {
            foreach (StockLevel::query()->where('location_id', $location->id)->orderBy('product_id')->get() as $level) {
                $product = $this->product($level->product_id, $resolved);

                $levels[] = [
                    'product_id' => $level->product_id,
                    'sku' => $product?->sku,
                    'name' => $product?->name,
                    'quantity' => $level->quantity,
                    'updated_at' => $level->updated_at?->toIso8601String(),
                ];
            }

            foreach (StockMovement::query()->where('location_id', $location->id)->orderByDesc('id')->limit(20)->get() as $movement) {
                $product = $this->product($movement->product_id, $resolved);

                $movements[] = [
                    'id' => $movement->id,
                    'product_id' => $movement->product_id,
                    'sku' => $product?->sku,
                    'name' => $product?->name,
                    'quantity' => $movement->quantity,
                    'reason' => $movement->reason->value,
                    'reason_label' => $movement->reason->label(),
                    'note' => $movement->note,
                    'created_at' => $movement->created_at?->toIso8601String(),
                ];
            }
        }

        $payload = [
            'locations' => $locations->map(static fn (Location $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'active' => $item->active,
            ])->values()->all(),
            'location' => $location instanceof Location ? [
                'id' => $location->id,
                'name' => $location->name,
            ] : null,
            'levels' => $levels,
            'movements' => $movements,
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/Stock', [
            ...$payload,
            'reasons' => self::reasonOptions(),
            'canManage' => Gate::allows('inventory.stock.manage'),
        ]);
    }

    public function store(RecordStockMovementRequest $request, Location $location): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.manage');

        /** @var array{product_sku: string, reason: string, quantity: string, note?: string|null} $validated */
        $validated = $request->validated();

        if (! $location->active) {
            throw ValidationException::withMessages([
                'location' => __('inventory::inventory.stock.errors.inactive_location'),
            ]);
        }

        $product = $this->products->findBySku($validated['product_sku']);

        if ($product === null) {
            throw ValidationException::withMessages([
                'product_sku' => __('inventory::inventory.stock.errors.unknown_product'),
            ]);
        }

        $reason = StockMovementReason::from($validated['reason']);

        try {
            $movement = $this->ledger->record(new StockMovementInput(
                locationId: $location->id,
                productId: $product->id,
                quantity: self::signedQuantity($reason, $validated['quantity']),
                reason: $reason,
                note: $validated['note'] ?? null,
                actorId: self::actorId($request),
            ));
        } catch (ProductNotInCatalog) {
            throw ValidationException::withMessages([
                'product_sku' => __('inventory::inventory.stock.errors.unknown_product'),
            ]);
        } catch (InactiveLocation) {
            throw ValidationException::withMessages([
                'location' => __('inventory::inventory.stock.errors.inactive_location'),
            ]);
        } catch (StockQuantityOverflow) {
            throw ValidationException::withMessages([
                'quantity' => __('inventory::inventory.stock.errors.out_of_range'),
            ]);
        } catch (InvalidStockMovement|InsufficientStock) {
            throw ValidationException::withMessages([
                'quantity' => __('inventory::inventory.stock.errors.rejected'),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['movement' => [
                'id' => $movement->id,
                'location_id' => $movement->locationId,
                'product_id' => $movement->productId,
                'quantity' => $movement->quantity,
                'reason' => $movement->reason->value,
                'note' => $movement->note,
                'occurred_at' => $movement->occurredAt->toIso8601String(),
            ]], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory::inventory.stock.recorded', ['name' => $product->name])]);

        return redirect()->route('inventory.stock.index', ['location' => $location->id]);
    }

    /**
     * @param  array<int, ProductData|null>  $resolved
     */
    private function product(int $productId, array &$resolved): ?ProductData
    {
        if (! array_key_exists($productId, $resolved)) {
            $resolved[$productId] = $this->products->find($productId);
        }

        return $resolved[$productId];
    }

    private static function signedQuantity(StockMovementReason $reason, string $quantity): string
    {
        if ($reason !== StockMovementReason::Issue || str_starts_with($quantity, '-')) {
            return $quantity;
        }

        return '-'.$quantity;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function reasonOptions(): array
    {
        return array_map(
            static fn (StockMovementReason $reason): array => ['value' => $reason->value, 'label' => $reason->label()],
            StockMovementReason::cases(),
        );
    }

    private static function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
