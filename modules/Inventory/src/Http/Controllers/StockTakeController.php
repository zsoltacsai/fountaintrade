<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\InvalidStockTake;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Inventory\Contracts\StockTakeData;
use FountainTrade\Inventory\Contracts\StockTakeLineData;
use FountainTrade\Inventory\Contracts\StockTakes;
use FountainTrade\Inventory\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class StockTakeController
{
    public function __construct(
        private StockTakes $stockTakes,
        private ProductCatalog $products,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.view');

        $locations = Location::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'active']);
        $names = $locations->pluck('name', 'id');

        $payload = [
            'locations' => $locations->map(static fn (Location $location): array => ['id' => $location->id, 'name' => $location->name, 'active' => $location->active])->values()->all(),
            'stock_takes' => array_map(static fn (StockTakeData $take): array => [
                'id' => $take->id,
                'location_id' => $take->locationId,
                'location_name' => $names->get($take->locationId),
                'status' => $take->status->value,
                'status_label' => $take->status->label(),
                'note' => $take->note,
                'opened_at' => $take->openedAt->toIso8601String(),
                'closed_at' => $take->closedAt?->toIso8601String(),
                'line_count' => count($take->lines),
            ], $this->stockTakes->recent(30)),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/StockTakes', [...$payload, 'canManage' => Gate::allows('inventory.stock.manage')]);
    }

    public function show(Request $request, int $stockTake): InertiaResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.view');

        $take = $this->stockTakes->find($stockTake);

        abort_if($take === null, 404);

        $products = $this->products->findMany(array_map(static fn (StockTakeLineData $line): int => $line->productId, $take->lines));
        $location = Location::query()->find($take->locationId);

        $payload = [
            'stock_take' => [
                'id' => $take->id,
                'location_id' => $take->locationId,
                'location_name' => $location?->name,
                'status' => $take->status->value,
                'status_label' => $take->status->label(),
                'note' => $take->note,
                'opened_at' => $take->openedAt->toIso8601String(),
                'closed_at' => $take->closedAt?->toIso8601String(),
                'lines' => array_map(static fn (StockTakeLineData $line): array => [
                    'product_id' => $line->productId,
                    'sku' => ($products[$line->productId] ?? null)?->sku,
                    'name' => ($products[$line->productId] ?? null)?->name,
                    'expected_quantity' => $line->expectedQuantity,
                    'counted_quantity' => $line->countedQuantity,
                    'variance' => $line->variance,
                    'applied_variance' => $line->appliedVariance,
                ], $take->lines),
            ],
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/StockTake', [...$payload, 'canManage' => Gate::allows('inventory.stock.manage')]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.manage');

        $validated = $request->validate([
            'location_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $take = $this->stockTakes->open((int) $validated['location_id'], isset($validated['note']) ? trim($validated['note']) : null, self::actorId($request));
        } catch (InactiveLocation) {
            throw ValidationException::withMessages(['location_id' => __('inventory::inventory.stock.errors.inactive_location')]);
        } catch (InvalidStockTake) {
            throw ValidationException::withMessages(['location_id' => __('inventory::inventory.stock_takes.errors.already_open')]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['stock_take' => ['id' => $take->id, 'status' => $take->status->value, 'location_id' => $take->locationId]], 201);
        }

        return redirect()->route('inventory.stock-takes.show', ['stockTake' => $take->id]);
    }

    public function count(Request $request, int $stockTake): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.manage');

        $input = $request->all();
        $quantity = $input['counted_quantity'] ?? null;

        if (is_string($quantity) && preg_match('/^\s*\d{1,9},\d{1,3}\s*$/', $quantity) === 1) {
            $input['counted_quantity'] = str_replace(',', '.', trim($quantity));
        }

        $validated = validator($input, [
            'product_sku' => ['required', 'string', 'max:64'],
            'counted_quantity' => ['required', 'string', 'regex:/^\d{1,9}(?:\.\d{1,3})?$/'],
        ])->validate();

        $product = $this->resolveCountedProduct(trim((string) $validated['product_sku']));

        try {
            $take = $this->stockTakes->count($stockTake, $product->id, (string) $validated['counted_quantity']);
        } catch (InvalidStockTake $rejected) {
            throw ValidationException::withMessages($rejected->reason === InvalidStockTake::REASON_ARCHIVED_INCREASE
                ? ['counted_quantity' => __('inventory::inventory.stock_takes.errors.archived_increase')]
                : ['product_sku' => __('inventory::inventory.stock_takes.errors.not_open')]);
        } catch (InvalidStockMovement) {
            throw ValidationException::withMessages(['counted_quantity' => __('inventory::inventory.stock_takes.errors.invalid_count')]);
        } catch (ProductNotInCatalog) {
            throw ValidationException::withMessages(['product_sku' => __('inventory::inventory.stock_takes.errors.unknown_code')]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['line_count' => count($take->lines)]);
        }

        return redirect()->route('inventory.stock-takes.show', ['stockTake' => $take->id]);
    }

    public function complete(Request $request, int $stockTake): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.manage');

        try {
            $take = $this->stockTakes->complete($stockTake, self::actorId($request));
        } catch (InvalidStockTake $rejected) {
            throw ValidationException::withMessages(['stock_take' => $rejected->reason === InvalidStockTake::REASON_LINE_REJECTED
                ? __('inventory::inventory.stock_takes.errors.line_rejected', ['product' => $this->productLabel($rejected->productId)])
                : __('inventory::inventory.stock_takes.errors.cannot_complete')]);
        } catch (InsufficientStock|StockQuantityOverflow|InactiveLocation) {
            throw ValidationException::withMessages(['stock_take' => __('inventory::inventory.stock_takes.errors.conflict')]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['stock_take' => ['id' => $take->id, 'status' => $take->status->value]]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory::inventory.stock_takes.completed')]);

        return redirect()->route('inventory.stock-takes.show', ['stockTake' => $take->id]);
    }

    public function removeLine(Request $request, int $stockTake, int $product): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.manage');

        try {
            $take = $this->stockTakes->removeLine($stockTake, $product);
        } catch (InvalidStockTake $rejected) {
            abort_if($rejected->reason === InvalidStockTake::REASON_LINE_NOT_FOUND, 404);

            throw ValidationException::withMessages(['stock_take' => __('inventory::inventory.stock_takes.errors.not_open')]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['line_count' => count($take->lines)]);
        }

        return redirect()->route('inventory.stock-takes.show', ['stockTake' => $take->id]);
    }

    public function cancel(Request $request, int $stockTake): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.manage');

        try {
            $take = $this->stockTakes->cancel($stockTake, self::actorId($request));
        } catch (InvalidStockTake) {
            throw ValidationException::withMessages(['stock_take' => __('inventory::inventory.stock_takes.errors.not_open')]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['stock_take' => ['id' => $take->id, 'status' => $take->status->value]]);
        }

        return redirect()->route('inventory.stock-takes.index');
    }

    private function resolveCountedProduct(string $code): ProductData
    {
        $bySku = $this->products->findBySku($code);
        $byBarcode = $this->products->findByBarcode($code);

        if ($bySku !== null && $byBarcode !== null && $bySku->id !== $byBarcode->id) {
            throw ValidationException::withMessages(['product_sku' => __('inventory::inventory.stock_takes.errors.ambiguous_code', ['sku' => $bySku->sku, 'other' => $byBarcode->sku])]);
        }

        return $bySku ?? $byBarcode ?? throw ValidationException::withMessages(['product_sku' => __('inventory::inventory.stock_takes.errors.unknown_code')]);
    }

    private function productLabel(int|string|null $productId): string
    {
        if ($productId === null) {
            return '-';
        }

        $product = $this->products->findMany([(int) $productId])[(int) $productId] ?? null;

        return $product === null ? '#'.$productId : $product->sku.' ('.$product->name.')';
    }

    private static function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
