<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Controllers;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Contracts\ProductionOrderStatus;
use FountainTrade\Manufacturing\Costing\CostEstimator;
use FountainTrade\Manufacturing\Http\OrderPresenter;
use FountainTrade\Manufacturing\Http\ProductionErrors;
use FountainTrade\Manufacturing\Http\Requests\AssembleRequest;
use FountainTrade\Manufacturing\Http\Requests\CancelOrderRequest;
use FountainTrade\Manufacturing\Http\Requests\CompleteOrderRequest;
use FountainTrade\Manufacturing\Http\Requests\ReverseCompletionRequest;
use FountainTrade\Manufacturing\Http\Requests\SaveOrderRequest;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\OrderOperation;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Models\QualityCheck;
use FountainTrade\Manufacturing\Orders\AssemblyService;
use FountainTrade\Manufacturing\Orders\CompletionInput;
use FountainTrade\Manufacturing\Orders\CompletionWriter;
use FountainTrade\Manufacturing\Orders\OrderAvailability;
use FountainTrade\Manufacturing\Orders\OrderInput;
use FountainTrade\Manufacturing\Orders\ProductionOrderWriter;
use FountainTrade\Manufacturing\Orders\ReversalWriter;
use FountainTrade\Manufacturing\Routing\RoutingPresenter;
use FountainTrade\Manufacturing\Routing\RoutingWriter;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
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
        private CompletionWriter $completions,
        private ModuleGate $gate,
        private CostEstimator $calculator,
        private ReversalWriter $reversals,
        private AssemblyService $assembly,
        private SettingsStore $settings,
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

    public function assembleCreate(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.manage');
        Gate::authorize('manufacturing.orders.complete');

        return $this->respond($request, 'manufacturing/Assemble', [
            'locations' => $this->activeLocations(),
            'default_location_id' => $this->settings->current()->defaultLocationId,
        ]);
    }

    public function show(Request $request, ProductionOrder $order): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.view');

        $order->load('components');
        $products = $this->presenter->productsFor([$order]);
        $availability = $order->status->isOpen() ? $this->availability->for($order) : null;
        $canManage = $request->user()?->can('manufacturing.orders.manage') ?? false;
        $withCosts = $this->costsVisible($request);
        $routing = $this->gate->enabled(RoutingWriter::FLAG);

        return $this->respond($request, 'manufacturing/OrderEdit', [
            'order' => $this->presenter->present($order, $products, $this->presenter->locationNames(), $availability ?? $this->plainComponents($order)),
            'locations' => $this->activeLocations(),
            'editable' => $order->status === ProductionOrderStatus::Planned && $canManage,
            'can_manage' => $canManage,
            'can_complete' => $request->user()?->can('manufacturing.orders.complete') ?? false,
            'completions' => array_values(Completion::query()->where('order_id', $order->id)->with('lines.lots')->orderBy('sequence')->get()->map(fn (Completion $completion): array => $this->presenter->presentCompletion($completion, $withCosts))->all()),
            'costs' => $withCosts ? $this->presenter->presentCosts($order) : null,
            'planned_costs' => $withCosts ? $this->plannedCosts($order) : null,
            'operations' => $routing ? array_values(OrderOperation::query()->where('order_id', $order->id)->orderBy('line_no')->get()->map(static fn (OrderOperation $operation): array => RoutingPresenter::orderOperation($operation))->all()) : [],
            'quality_checks' => $routing ? array_values(QualityCheck::query()->where('order_id', $order->id)->orderBy('id')->get()->map(static fn (QualityCheck $check): array => RoutingPresenter::qualityCheck($check))->all()) : [],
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

    public function start(Request $request, ProductionOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.complete');

        return $this->saved($request, $this->run(fn (): ProductionOrder => $this->writer->start($order, $request->user()?->id)), 200);
    }

    public function complete(CompleteOrderRequest $request, ProductionOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.complete');

        $good = $request->validated('good_quantity');
        $scrap = $request->validated('scrap_quantity');
        $lot = $request->validated('lot_number');
        $expires = $request->validated('expires_on');
        $completion = $this->run(fn (): Completion => $this->completions->complete($order, new CompletionInput(
            (string) $request->validated('operation_key'),
            $good === null ? '0' : (string) $good,
            $scrap === null ? '0' : (string) $scrap,
            $lot === null ? null : (string) $lot,
            $expires === null ? null : (string) $expires,
            $this->substitutions((array) $request->validated('substitutions', [])),
            $this->byProducts((array) $request->validated('by_products', [])),
        ), $request->user()?->id));

        if ($request->wantsJson() && ! $request->inertia()) {
            $fresh = ProductionOrder::query()->with('components')->findOrFail($order->id);

            return response()->json([
                'order' => $this->presenter->present($fresh, $this->presenter->productsFor([$fresh]), $this->presenter->locationNames(), $this->plainComponents($fresh)),
                'completion' => $this->presenter->presentCompletion($completion, $this->costsVisible($request)),
            ], $completion->wasRecentlyCreated ? 201 : 200);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('manufacturing::orders.completed')]);

        return redirect()->route('manufacturing.orders.show', $order);
    }

    public function reverse(ReverseCompletionRequest $request, ProductionOrder $order, int $completion): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.manage');

        $original = Completion::query()->where('order_id', $order->id)->whereKey($completion)->firstOrFail();
        $reversal = $this->run(fn (): Completion => $this->reversals->reverse($order, $original, (string) $request->validated('operation_key'), (string) $request->validated('reason'), $request->user()?->id));

        if ($request->wantsJson() && ! $request->inertia()) {
            $fresh = ProductionOrder::query()->with('components')->findOrFail($order->id);

            return response()->json([
                'order' => $this->presenter->present($fresh, $this->presenter->productsFor([$fresh]), $this->presenter->locationNames(), $this->plainComponents($fresh)),
                'completion' => $this->presenter->presentCompletion($reversal, $this->costsVisible($request)),
            ], $reversal->wasRecentlyCreated ? 201 : 200);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('manufacturing::orders.reversed')]);

        return redirect()->route('manufacturing.orders.show', $order);
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, int>
     */
    private function substitutions(array $rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            $component = $this->products->findBySku(trim((string) ($row['component_sku'] ?? '')));
            $substitute = $this->products->findBySku(trim((string) ($row['substitute_sku'] ?? '')));

            if ($component === null || $substitute === null) {
                throw ProductionErrors::toValidation(InvalidProduction::invalidSubstitute());
            }

            $result[$component->id] = $substitute->id;
        }

        return $result;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, string>
     */
    private function byProducts(array $rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            $product = $this->products->findBySku(trim((string) ($row['sku'] ?? '')));

            if ($product === null) {
                throw ProductionErrors::toValidation(InvalidProduction::invalidByProduct());
            }

            $result[$product->id] = (string) ($row['quantity'] ?? '0');
        }

        return $result;
    }

    public function close(CancelOrderRequest $request, ProductionOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.manage');

        return $this->saved($request, $this->run(fn (): ProductionOrder => $this->writer->close($order, (string) $request->validated('reason'), $request->user()?->id)), 200);
    }

    public function assemble(AssembleRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.manage');
        Gate::authorize('manufacturing.orders.complete');

        $product = $this->products->findBySku(trim((string) $request->validated('product_sku')));

        if ($product === null) {
            throw ProductionErrors::toValidation(InvalidProduction::unknownProduct((string) $request->validated('product_sku')));
        }

        $lot = $request->validated('lot_number');
        $expires = $request->validated('expires_on');
        $note = $request->validated('note');
        $order = $this->run(fn (): ProductionOrder => $this->assembly->assemble(
            new OrderInput($product->id, (int) $request->validated('location_id'), (string) $request->validated('planned_quantity'), null, $note === null ? null : (string) $note),
            (string) $request->validated('operation_key'),
            $lot === null ? null : (string) $lot,
            $expires === null ? null : (string) $expires,
            $request->user()?->id,
        ));

        return $this->saved($request, $order, 201);
    }

    public function cancel(CancelOrderRequest $request, ProductionOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.manage');

        return $this->saved($request, $this->run(fn (): ProductionOrder => $this->writer->cancel($order, (string) $request->validated('reason'), $request->user()?->id)), 200);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function run(callable $action): mixed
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

    private function costsVisible(Request $request): bool
    {
        return $this->gate->enabled(CompletionWriter::COSTING_FLAG) && ($request->user()?->can('manufacturing.costs.view') ?? false);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function plannedCosts(ProductionOrder $order): ?array
    {
        $bom = $order->bom_id === null ? null : Bom::query()->find($order->bom_id);

        if ($bom === null) {
            return null;
        }

        $planned = $this->run(fn () => $this->calculator->estimate($bom, Quantity::toMillis($order->planned_quantity)));
        $total = $planned->total() - $planned->byProductCredit;

        return [
            'currency' => $planned->currencyCode,
            'material' => $planned->material,
            'labor' => $planned->labor,
            'overhead' => $planned->overhead,
            'by_product_credit' => $planned->byProductCredit,
            'total' => $total,
            'unit_cost' => $planned->unitCost,
            'incomplete' => $planned->incomplete,
            'estimate' => true,
        ];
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
