<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductCategoryCatalog;
use FountainTrade\Catalog\Contracts\ProductCategoryData;
use FountainTrade\Catalog\Contracts\ProductIdLookup;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientLotStock;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockLot;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\OperationKeyReused;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockLots;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementData;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Inventory\Http\Requests\RecordStockMovementRequest;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Models\StockLevel;
use FountainTrade\Inventory\Models\StockMovement;
use FountainTrade\Inventory\Services\IdempotentOperations;
use Illuminate\Database\Eloquent\Builder;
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
        private ProductIdLookup $productIds,
        private ProductCategoryCatalog $categories,
        private StockLots $lots,
        private IdempotentOperations $operations,
    ) {}

    private const int PAGE_SIZE = 50;

    private const int EXPIRY_WARNING_DAYS = 30;

    private const array STATUSES = ['all', 'in_stock', 'low', 'zero'];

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
        $filters = self::filters($request);
        $pagination = ['page' => 1, 'per_page' => self::PAGE_SIZE, 'total' => 0, 'last_page' => 1];

        if ($location instanceof Location) {
            $page = $this->levelQuery($location, $filters)->orderBy('product_id')->paginate(self::PAGE_SIZE)->withQueryString();
            $stockLevels = collect($page->items());
            $pagination = ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()];
            $recent = StockMovement::query()->where('location_id', $location->id)->with('allocations.lot')->orderByDesc('id')->limit(20)->get();
            $resolved = $this->products->findMany(array_values(array_unique([...$stockLevels->pluck('product_id')->all(), ...$recent->pluck('product_id')->all()])));

            foreach ($stockLevels as $level) {
                $product = $resolved[$level->product_id] ?? null;

                $levels[] = [
                    'product_id' => $level->product_id,
                    'sku' => $product?->sku,
                    'name' => $product?->name,
                    'quantity' => $level->quantity,
                    'updated_at' => $level->updated_at?->toIso8601String(),
                ];
            }

            foreach ($recent as $movement) {
                $product = $resolved[$movement->product_id] ?? null;

                $movements[] = [
                    'id' => $movement->id,
                    'product_id' => $movement->product_id,
                    'sku' => $product?->sku,
                    'name' => $product?->name,
                    'quantity' => $movement->quantity,
                    'reason' => $movement->reason->value,
                    'reason_label' => $movement->reason->label(),
                    'note' => $movement->note,
                    'lots' => self::lotPayload($movement->toData()->lots),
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
            'filters' => $filters,
            'pagination' => $pagination,
            'expiring_count' => $location instanceof Location ? count($this->lots->expiring(now()->addDays(self::EXPIRY_WARNING_DAYS)->toDateString(), $location->id)) : 0,
            'categories' => array_map(static fn (ProductCategoryData $category): array => ['id' => $category->id, 'name' => $category->name], $this->categories->all()),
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

    /**
     * @return array{q: string, category_id: int|null, status: string}
     */
    private static function filters(Request $request): array
    {
        $term = $request->query('q');
        $category = $request->integer('category_id');
        $status = $request->query('status');

        return [
            'q' => is_string($term) ? mb_substr(trim($term), 0, 120) : '',
            'category_id' => $category > 0 ? $category : null,
            'status' => is_string($status) && in_array($status, self::STATUSES, true) ? $status : 'all',
        ];
    }

    /**
     * @param  array{q: string, category_id: int|null, status: string}  $filters
     * @return Builder<StockLevel>
     */
    private function levelQuery(Location $location, array $filters): Builder
    {
        $query = StockLevel::query()->where('location_id', $location->id);

        if ($filters['q'] !== '' || $filters['category_id'] !== null) {
            $query->whereIn('product_id', $this->productIds->idsMatching($filters['q'], $filters['category_id']));
        }

        match ($filters['status']) {
            'in_stock' => $query->where('quantity', '>', 0),
            'zero' => $query->where('quantity', '<=', 0),
            'low' => $query->whereExists(static function (\Illuminate\Database\Query\Builder $threshold): void {
                $threshold->selectRaw('1')
                    ->from('inventory_stock_thresholds as thresholds')
                    ->whereColumn('thresholds.tenant_id', 'inventory_stock_levels.tenant_id')
                    ->whereColumn('thresholds.location_id', 'inventory_stock_levels.location_id')
                    ->whereColumn('thresholds.product_id', 'inventory_stock_levels.product_id')
                    ->whereColumn('inventory_stock_levels.quantity', '<=', 'thresholds.min_quantity');
            }),
            default => null,
        };

        return $query;
    }

    public function store(RecordStockMovementRequest $request, Location $location): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.manage');

        /** @var array{product_sku: string, reason: string, quantity: string, note?: string|null, lot_number?: string|null, expires_on?: string|null, operation_key?: string|null} $validated */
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
        $quantity = self::signedQuantity($reason, $validated['quantity']);
        $lotNumber = $validated['lot_number'] ?? null;
        $lots = $lotNumber === null ? [] : [new StockLotQuantity($lotNumber, $validated['expires_on'] ?? null, ltrim($quantity, '+-'))];

        try {
            [$movement, $replayed] = $this->operations->run(
                'movement',
                $validated['operation_key'] ?? null,
                ['location' => $location->id, 'product' => $product->id, 'reason' => $reason->value, 'quantity' => $quantity, 'note' => $validated['note'] ?? null, 'lot' => $lotNumber, 'expires_on' => $validated['expires_on'] ?? null],
                function () use ($location, $product, $quantity, $reason, $validated, $request, $lots): array {
                    $recorded = $this->ledger->record(new StockMovementInput(
                        locationId: $location->id,
                        productId: $product->id,
                        quantity: $quantity,
                        reason: $reason,
                        note: $validated['note'] ?? null,
                        actorId: self::actorId($request),
                        lots: $lots,
                    ));

                    return [$recorded->id, $recorded];
                },
                static fn (int $id): StockMovementData => StockMovement::query()->with('allocations.lot')->findOrFail($id)->toData(),
            );
        } catch (OperationKeyReused) {
            throw ValidationException::withMessages(['operation_key' => __('inventory::inventory.stock.errors.operation_key_reused')]);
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
        } catch (InvalidStockLot|InsufficientLotStock) {
            throw ValidationException::withMessages([
                'lot_number' => __('inventory::inventory.stock.errors.lot_rejected'),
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
                'lots' => self::lotPayload($movement->lots),
                'occurred_at' => $movement->occurredAt->toIso8601String(),
            ]], $replayed ? 200 : 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory::inventory.stock.recorded', ['name' => $product->name])]);

        return redirect()->route('inventory.stock.index', ['location' => $location->id]);
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     * @return list<array{lot_number: string, expires_on: string|null, quantity: string}>
     */
    private static function lotPayload(array $lots): array
    {
        return array_map(
            static fn (StockLotQuantity $lot): array => ['lot_number' => $lot->lotNumber, 'expires_on' => $lot->expiresOn, 'quantity' => $lot->quantity],
            $lots,
        );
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
            StockMovementReason::manual(),
        );
    }

    private static function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
