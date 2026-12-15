<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientLotStock;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockLot;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\InvalidStockTransfer;
use FountainTrade\Inventory\Contracts\OperationKeyReused;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Inventory\Contracts\StockTransferData;
use FountainTrade\Inventory\Contracts\StockTransferInput;
use FountainTrade\Inventory\Contracts\StockTransferLineData;
use FountainTrade\Inventory\Contracts\StockTransferLineInput;
use FountainTrade\Inventory\Contracts\StockTransfers;
use FountainTrade\Inventory\Http\Requests\StoreStockTransferRequest;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Services\IdempotentOperations;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class StockTransferController
{
    public function __construct(
        private StockTransfers $transfers,
        private ProductCatalog $products,
        private IdempotentOperations $operations,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.view');

        $locations = Location::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'active']);
        $recent = $this->transfers->recent(20);
        $products = $this->products->findMany(array_merge(...array_map(
            static fn (StockTransferData $transfer): array => array_map(static fn (StockTransferLineData $line): int => $line->productId, $transfer->lines),
            $recent,
        )));

        $payload = [
            'locations' => $locations->map(static fn (Location $location): array => ['id' => $location->id, 'name' => $location->name, 'active' => $location->active])->values()->all(),
            'transfers' => array_map(static fn (StockTransferData $transfer): array => [
                'id' => $transfer->id,
                'from_location_id' => $transfer->fromLocationId,
                'to_location_id' => $transfer->toLocationId,
                'note' => $transfer->note,
                'occurred_at' => $transfer->occurredAt->toIso8601String(),
                'lines' => array_map(static fn (StockTransferLineData $line): array => [
                    'product_id' => $line->productId,
                    'sku' => ($products[$line->productId] ?? null)?->sku,
                    'name' => ($products[$line->productId] ?? null)?->name,
                    'quantity' => $line->quantity,
                ], $transfer->lines),
            ], $recent),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/Transfers', [
            ...$payload,
            'canManage' => Gate::allows('inventory.stock.manage'),
        ]);
    }

    public function store(StoreStockTransferRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.manage');

        /** @var array{from_location_id: int|string, to_location_id: int|string, note?: string|null, operation_key?: string|null, lines: list<array{product_sku: string, quantity: string}>} $validated */
        $validated = $request->validated();
        $lines = [];

        foreach ($validated['lines'] as $index => $line) {
            $product = $this->products->findBySku($line['product_sku']);

            if ($product === null) {
                throw ValidationException::withMessages(['lines.'.$index.'.product_sku' => __('inventory::inventory.stock.errors.unknown_product')]);
            }

            $lines[] = new StockTransferLineInput($product->id, $line['quantity']);
        }

        try {
            [$transfer, $replayed] = $this->operations->run(
                'transfer',
                $validated['operation_key'] ?? null,
                ['from' => (int) $validated['from_location_id'], 'to' => (int) $validated['to_location_id'], 'note' => $validated['note'] ?? null, 'lines' => array_map(static fn (StockTransferLineInput $line): array => [$line->productId, $line->quantity], $lines)],
                function () use ($validated, $lines, $request): array {
                    $made = $this->transfers->transfer(new StockTransferInput(
                        fromLocationId: (int) $validated['from_location_id'],
                        toLocationId: (int) $validated['to_location_id'],
                        lines: $lines,
                        note: $validated['note'] ?? null,
                        actorId: self::actorId($request),
                    ));

                    return [$made->id, $made];
                },
                fn (int $id): StockTransferData => $this->transfers->find($id) ?? throw new ModelNotFoundException,
            );
        } catch (OperationKeyReused) {
            throw ValidationException::withMessages(['operation_key' => __('inventory::inventory.stock.errors.operation_key_reused')]);
        } catch (InvalidStockTransfer) {
            throw ValidationException::withMessages(['lines' => __('inventory::inventory.transfers.errors.invalid')]);
        } catch (ProductNotInCatalog) {
            throw ValidationException::withMessages(['lines' => __('inventory::inventory.stock.errors.unknown_product')]);
        } catch (InactiveLocation) {
            throw ValidationException::withMessages(['to_location_id' => __('inventory::inventory.stock.errors.inactive_location')]);
        } catch (StockQuantityOverflow) {
            throw ValidationException::withMessages(['lines' => __('inventory::inventory.stock.errors.out_of_range')]);
        } catch (InvalidStockLot|InsufficientLotStock) {
            throw ValidationException::withMessages(['lines' => __('inventory::inventory.transfers.errors.lot')]);
        } catch (InvalidStockMovement|InsufficientStock) {
            throw ValidationException::withMessages(['lines' => __('inventory::inventory.transfers.errors.insufficient')]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['transfer' => [
                'id' => $transfer->id,
                'from_location_id' => $transfer->fromLocationId,
                'to_location_id' => $transfer->toLocationId,
                'lines' => array_map(static fn (StockTransferLineData $line): array => ['product_id' => $line->productId, 'quantity' => $line->quantity], $transfer->lines),
            ]], $replayed ? 200 : 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory::inventory.transfers.recorded', ['count' => count($transfer->lines)])]);

        return redirect()->route('inventory.transfers.index');
    }

    private static function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
