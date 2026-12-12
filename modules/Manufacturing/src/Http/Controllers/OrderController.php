<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Controllers;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Http\OrderPresenter;
use FountainTrade\Manufacturing\Http\ProductionErrors;
use FountainTrade\Manufacturing\Http\Requests\CancelOrderRequest;
use FountainTrade\Manufacturing\Http\Requests\SaveOrderRequest;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Orders\OrderAvailability;
use FountainTrade\Manufacturing\Orders\OrderInput;
use FountainTrade\Manufacturing\Orders\ProductionOrderWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class OrderController
{
    private const int PER_PAGE = 25;

    public function __construct(
        private ProductionOrderWriter $writer,
        private OrderPresenter $presenter,
        private OrderAvailability $availability,
        private ProductCatalog $products,
        private LocationDirectory $locations,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.view');

        $status = ProductionOrderStatus::tryFrom((string) $request->query('status'));
        $query = ProductionOrder::query()->orderByDesc('id');

        if ($status !== null) {
            $query->where('status', $status->value);
        }

        $page = $query->paginate(self::PER_PAGE)->withQueryString();
        $orders = array_values($page->getCollection()->all());
        $products = $this->presenter->productsFor($orders);
        $locations = $this->presenter->locationNames();

        return $this->respond($request, 'manufacturing/Orders', [
            'orders' => array_map(fn (ProductionOrder $order): array => $this->presenter->present($order, $products, $locations), $orders),
            'filters' => ['status' => $status?->value],
            'statuses' => array_map(static fn (ProductionOrderStatus $item): array => ['value' => $item->value, 'label' => $item->label()], ProductionOrderStatus::cases()),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'can_manage' => $request->user()?->can('manufacturing.orders.manage') ?? false,
        ]);
    }

    public function create(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.manage');

        return $this->respond($request, 'manufacturing/OrderEdit', [
            'order' => null,
            'locations' => $this->activeLocations(),
            'editable' => true,
        ]);
    }

    public function show(Request $request, ProductionOrder $order): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.view');

        $order->load('components');
        $products = $this->presenter->productsFor([$order]);
        $availability = $order->status->isOpen() ? $this->availability->for($order) : null;
        $canManage = $request->user()?->can('manufacturing.orders.manage') ?? false;

        return $this->respond($request, 'manufacturing/OrderEdit', [
            'order' => $this->presenter->present($order, $products, $this->presenter->locationNames(), $availability ?? $this->plainComponents($order)),
            'locations' => $this->activeLocations(),
            'editable' => $order->status === ProductionOrderStatus::Planned && $canManage,
            'can_manage' => $canManage,
        ]);
    }

    public function store(SaveOrderRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.manage');

        $order = $this->run(fn (): ProductionOrder => $this->writer->create($this->input($request), $request->user()?->id));

        return $this->saved($request, $order, 201);
    }

    public function update(SaveOrderRequest $request, ProductionOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.manage');

        return $this->saved($request, $this->run(fn (): ProductionOrder => $this->writer->update($order, $this->input($request), $request->user()?->id)), 200);
    }

    public function release(Request $request, ProductionOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.manage');

        return $this->saved($request, $this->run(fn (): ProductionOrder => $this->writer->release($order, $request->user()?->id)), 200);
    }

    public function cancel(CancelOrderRequest $request, ProductionOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.manage');

        return $this->saved($request, $this->run(fn (): ProductionOrder => $this->writer->cancel($order, (string) $request->validated('reason'), $request->user()?->id)), 200);
    }

    /**
     * @param  callable(): ProductionOrder  $action
     */
    private function run(callable $action): ProductionOrder
    {
        try {
            return $action();
        } catch (InvalidProduction $exception) {
            throw ProductionErrors::toValidation($exception);
        }
    }

    private function input(SaveOrderRequest $request): OrderInput
    {
        $product = $this->products->findBySku(trim((string) $request->validated('product_sku')));

        if ($product === null) {
            throw ProductionErrors::toValidation(InvalidProduction::unknownProduct((string) $request->validated('product_sku')));
        }

        $due = $request->validated('due_on');
        $note = $request->validated('note');

        return new OrderInput(
            productId: $product->id,
            locationId: (int) $request->validated('location_id'),
            plannedQuantity: (string) $request->validated('planned_quantity'),
            dueOn: $due === null ? null : (string) $due,
            note: $note === null ? null : (string) $note,
        );
    }

    private function saved(Request $request, ProductionOrder $order, int $status): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            $order->loadMissing('components');

            return response()->json(['order' => $this->presenter->present($order, $this->presenter->productsFor([$order]), $this->presenter->locationNames(), $this->plainComponents($order))], $status);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('manufacturing::orders.saved')]);

        return redirect()->route('manufacturing.orders.show', $order);
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function plainComponents(ProductionOrder $order): array
    {
        $plain = [];

        foreach ($order->components as $component) {
            $plain[$component->component_product_id] = ['required' => $component->required_quantity, 'consumed' => $component->consumed_quantity];
        }

        return $plain;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function activeLocations(): array
    {
        $result = [];

        foreach ($this->locations->all() as $location) {
            if ($location->active) {
                $result[] = ['id' => $location->id, 'name' => $location->name];
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function respond(Request $request, string $component, array $payload): InertiaResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render($component, $payload);
    }
}
