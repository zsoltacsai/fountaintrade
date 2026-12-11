<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\LocationData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Contracts\SupplierData;
use FountainTrade\Purchasing\Contracts\SupplierDirectory;
use FountainTrade\Purchasing\Http\PurchaseErrors;
use FountainTrade\Purchasing\Http\ReceiptPresenter;
use FountainTrade\Purchasing\Http\Requests\CloseOrderShortRequest;
use FountainTrade\Purchasing\Http\Requests\ReceiveOrderRequest;
use FountainTrade\Purchasing\Http\Requests\SaveOrderRequest;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\OrderLine;
use FountainTrade\Purchasing\Purchasing\OrderStatus;
use FountainTrade\Purchasing\Purchasing\PurchaseLinePreparer;
use FountainTrade\Purchasing\Purchasing\PurchaseOrders;
use FountainTrade\Purchasing\Purchasing\Quantity;
use FountainTrade\Purchasing\Purchasing\ReceiveOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class OrderController
{
    private const int PER_PAGE = 25;

    public function __construct(
        private SupplierDirectory $suppliers,
        private LocationDirectory $locations,
        private PurchaseOrders $orders,
        private PurchaseLinePreparer $preparer,
        private ReceiveOrder $receiving,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('purchasing.view');

        $filters = Validator::make($request->query(), [
            'status' => ['nullable', 'string', Rule::enum(OrderStatus::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $page = Order::query()
            ->with('lines')
            ->when(
                isset($filters['status']),
                static fn ($query) => $query->where('status', $filters['status']),
            )
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $locale = app()->getLocale();
        $payload = [
            'currency' => $this->currency(),
            'status' => $filters['status'] ?? null,
            'orders' => $this->serializeMany(array_values($page->getCollection()->all()), $locale),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
            'suppliers' => array_values(array_map(static fn (SupplierData $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
            ], array_filter($this->suppliers->all(), static fn (SupplierData $supplier): bool => $supplier->active))),
            'locations' => array_values(array_map(static fn (LocationData $location): array => [
                'id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
            ], array_filter($this->locations->all(), static fn (LocationData $location): bool => $location->active))),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('purchasing/Orders', [
            ...$payload,
            'canManage' => Gate::allows('purchasing.manage'),
            'canCloseOrders' => Gate::allows('purchasing.orders.close'),
        ]);
    }

    public function store(SaveOrderRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        $order = $this->guard(fn (): Order => $this->orders->create(
            ...$this->arguments($request),
            actorId: $this->actorId($request),
        ));

        return $this->respond($request, $order, 'purchasing::purchasing.orders.order_created', 201);
    }

    public function update(SaveOrderRequest $request, Order $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        $order = $this->guard(fn (): Order => $this->orders->update(
            $order,
            ...$this->arguments($request),
            actorId: $this->actorId($request),
        ));

        return $this->respond($request, $order, 'purchasing::purchasing.orders.order_updated');
    }

    public function place(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        $order = $this->guard(fn (): Order => $this->orders->place($order, $this->actorId($request)));

        return $this->respond($request, $order, 'purchasing::purchasing.orders.order_placed');
    }

    public function cancel(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        $order = $this->guard(fn (): Order => $this->orders->cancel($order, $this->actorId($request)));

        return $this->respond($request, $order, 'purchasing::purchasing.orders.order_cancelled');
    }

    public function closeShort(CloseOrderShortRequest $request, Order $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.orders.close');

        /** @var array{reason: string} $validated */
        $validated = $request->validated();

        $order = $this->guard(fn (): Order => $this->orders->closeShort($order, $validated['reason'], $this->actorId($request)));

        return $this->respond($request, $order, 'purchasing::purchasing.orders.order_closed_short');
    }

    public function receive(ReceiveOrderRequest $request, Order $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        /** @var array{idempotency_key: string, note?: string|null, delivery_note_number?: string|null, delivery_note_override_reason?: string|null, lines: list<array{order_line_id: int, quantity: string}>} $validated */
        $validated = $request->validated();

        try {
            $outcome = $this->receiving->complete(
                $order,
                $validated['idempotency_key'],
                $validated['note'] ?? null,
                $validated['delivery_note_number'] ?? null,
                $this->actorId($request),
                array_map(static fn (array $line): array => [
                    'order_line_id' => (int) $line['order_line_id'],
                    'quantity' => $line['quantity'],
                ], $validated['lines']),
                $validated['delivery_note_override_reason'] ?? null,
            );
        } catch (InvalidPurchase $exception) {
            throw PurchaseErrors::toValidation($exception);
        } catch (InactiveLocation) {
            throw ValidationException::withMessages([
                'location_id' => __('purchasing::purchasing.errors.inactive_location'),
            ]);
        } catch (ProductNotInCatalog) {
            throw ValidationException::withMessages([
                'lines' => __('purchasing::purchasing.errors.unknown_product'),
            ]);
        } catch (InvalidStockMovement|StockQuantityOverflow) {
            throw ValidationException::withMessages([
                'lines' => __('purchasing::purchasing.errors.stock_rejected'),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            $locale = app()->getLocale();
            $current = $outcome->order ?? $order->load('lines');

            return response()->json([
                'receipt' => ReceiptPresenter::present($outcome->receipt, $locale),
                'order' => $this->serializeMany([$current], $locale)[0],
                'replayed' => $outcome->replayed,
            ], $outcome->replayed ? 200 : 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchasing::purchasing.orders.order_received', ['number' => $order->number, 'id' => $outcome->receipt->id])]);

        return redirect()->route('purchasing.orders.index');
    }

    /**
     * @param  callable(): Order  $action
     *
     * @throws ValidationException
     */
    private function guard(callable $action): Order
    {
        try {
            return $action();
        } catch (InvalidPurchase $exception) {
            throw PurchaseErrors::toValidation($exception);
        }
    }

    /**
     * @return array{supplierId: int, locationId: int, expectedOn: string|null, note: string|null, lines: list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>}
     */
    private function arguments(SaveOrderRequest $request): array
    {
        /** @var array{supplier_id: int, location_id: int, expected_on?: string|null, note?: string|null, lines: list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>} $validated */
        $validated = $request->validated();

        return [
            'supplierId' => (int) $validated['supplier_id'],
            'locationId' => (int) $validated['location_id'],
            'expectedOn' => $validated['expected_on'] ?? null,
            'note' => $validated['note'] ?? null,
            'lines' => $validated['lines'],
        ];
    }

    private function respond(Request $request, Order $order, string $message, int $status = 200): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['order' => $this->serializeMany([$order], app()->getLocale())[0]], $status);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __($message, ['number' => $order->number])]);

        return redirect()->route('purchasing.orders.index');
    }

    /**
     * @param  list<Order>  $orders
     * @return list<array<string, mixed>>
     */
    private function serializeMany(array $orders, string $locale): array
    {
        $productIds = [];

        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                $productIds[$line->product_id] = $line->product_id;
            }
        }

        $skus = array_map(
            static fn ($product): string => $product->sku,
            $productIds === [] ? [] : $this->preparer->products(array_values($productIds)),
        );

        return array_map(fn (Order $order): array => $this->serialize($order, $locale, $skus), $orders);
    }

    /**
     * @param  array<int, string>  $skus
     * @return array<string, mixed>
     */
    private function serialize(Order $order, string $locale, array $skus): array
    {
        $money = static fn (int $amount): string => Money::ofMinor($amount, $order->currency_code)->format($locale);

        return [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status->value,
            'supplier_id' => $order->supplier_id,
            'supplier_name' => $order->supplier_name,
            'location_id' => $order->location_id,
            'currency' => $order->currency_code,
            'net_total' => $order->net_total,
            'vat_total' => $order->vat_total,
            'gross_total' => $order->gross_total,
            'net_total_formatted' => $money($order->net_total),
            'vat_total_formatted' => $money($order->vat_total),
            'gross_total_formatted' => $money($order->gross_total),
            'expected_on' => $order->expected_on?->toDateString(),
            'note' => $order->note,
            'placed_at' => $order->placed_at?->toIso8601String(),
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
            'closed_at' => $order->closed_at?->toIso8601String(),
            'close_reason' => $order->close_reason,
            'created_at' => $order->created_at->toIso8601String(),
            'editable' => $order->status->isEditable(),
            'can_place' => $order->status->canTransitionTo(OrderStatus::Ordered),
            'can_cancel' => $order->status->canTransitionTo(OrderStatus::Cancelled),
            'can_close_short' => $order->status->canTransitionTo(OrderStatus::ClosedShort),
            'can_receive' => $order->status->canReceive(),
            'lines' => $order->lines->map(static fn (OrderLine $line): array => [
                'id' => $line->id,
                'product_id' => $line->product_id,
                'product_sku' => $skus[$line->product_id] ?? null,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'received_quantity' => $line->received_quantity,
                'remaining_quantity' => Quantity::format(max(0, Quantity::thousandths($line->quantity) - Quantity::thousandths($line->received_quantity))),
                'unit_cost' => Money::ofMinor($line->unit_cost_net, $order->currency_code)->majorAmount(),
                'unit_cost_net_formatted' => Money::ofMinor($line->unit_cost_net, $order->currency_code)->format($locale),
                'vat_rate_bp' => $line->vat_rate_basis_points,
                'net_total_formatted' => Money::ofMinor($line->net_total, $order->currency_code)->format($locale),
                'vat_total_formatted' => Money::ofMinor($line->vat_total, $order->currency_code)->format($locale),
                'gross_total_formatted' => Money::ofMinor($line->gross_total, $order->currency_code)->format($locale),
            ])->values()->all(),
        ];
    }

    private function currency(): string
    {
        try {
            return $this->preparer->currencyCode();
        } catch (InvalidPurchase $exception) {
            throw PurchaseErrors::toValidation($exception);
        }
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
