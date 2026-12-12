<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Controllers;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Manufacturing\Contracts\BomDirectory;
use FountainTrade\Manufacturing\Contracts\BomFulfilment;
use FountainTrade\Manufacturing\Contracts\BomStatus;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Http\BomInputMapper;
use FountainTrade\Manufacturing\Http\BomPresenter;
use FountainTrade\Manufacturing\Http\ProductionErrors;
use FountainTrade\Manufacturing\Http\Requests\SaveBomRequest;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Services\BomWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class BomController
{
    private const int PER_PAGE = 25;

    public function __construct(
        private BomWriter $writer,
        private BomInputMapper $mapper,
        private BomPresenter $presenter,
        private BomDirectory $directory,
        private ProductCatalog $products,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.boms.view');

        $status = BomStatus::tryFrom((string) $request->query('status'));
        $term = trim((string) $request->query('q', ''));
        $query = Bom::query()->orderBy('product_id')->orderByDesc('version');

        if ($status !== null) {
            $query->where('status', $status->value);
        }

        if ($term !== '') {
            $query->whereIn('product_id', array_map(static fn ($product): int => $product->id, $this->products->search($term, 50)));
        }

        $page = $query->with('lines.substitutes', 'outputs')->paginate(self::PER_PAGE)->withQueryString();
        $boms = array_values($page->getCollection()->map(static fn (Bom $bom) => $bom->toData())->all());
        $products = $this->presenter->productsFor($boms);
        $payload = [
            'boms' => array_map(fn ($bom): array => $this->summary($this->presenter->present($bom, $products)), $boms),
            'filters' => ['status' => $status?->value, 'q' => $term],
            'statuses' => array_map(static fn (BomStatus $item): array => ['value' => $item->value, 'label' => $item->label()], BomStatus::cases()),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'can_manage' => $request->user()?->can('manufacturing.boms.manage') ?? false,
        ];

        return $this->respond($request, 'manufacturing/Boms', $payload);
    }

    public function create(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.boms.manage');

        return $this->respond($request, 'manufacturing/BomEdit', [
            'bom' => null,
            'fulfilments' => $this->fulfilments(),
            'editable' => true,
        ]);
    }

    public function show(Request $request, Bom $bom): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.boms.view');

        $data = $bom->toData();
        $products = $this->presenter->productsFor([$data]);

        return $this->respond($request, 'manufacturing/BomEdit', [
            'bom' => $this->presenter->present($data, $products),
            'fulfilments' => $this->fulfilments(),
            'editable' => $bom->status === BomStatus::Draft && ($request->user()?->can('manufacturing.boms.manage') ?? false),
            'can_manage' => $request->user()?->can('manufacturing.boms.manage') ?? false,
        ]);
    }

    public function store(SaveBomRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.boms.manage');

        $bom = $this->run(fn (): Bom => $this->writer->create($this->mapper->map($request->validated()), $request->user()?->id));

        return $this->saved($request, $bom, 201);
    }

    public function update(SaveBomRequest $request, Bom $bom): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.boms.manage');

        $saved = $this->run(fn (): Bom => $this->writer->update($bom, $this->mapper->map($request->validated(), $bom->product_id), $request->user()?->id));

        return $this->saved($request, $saved, 200);
    }

    public function newVersion(Request $request, Bom $bom): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.boms.manage');

        return $this->saved($request, $this->run(fn (): Bom => $this->writer->newVersion($bom, $request->user()?->id)), 201);
    }

    public function activate(Request $request, Bom $bom): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.boms.manage');

        return $this->saved($request, $this->run(fn (): Bom => $this->writer->activate($bom, $request->user()?->id)), 200);
    }

    public function archive(Request $request, Bom $bom): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.boms.manage');

        return $this->saved($request, $this->run(fn (): Bom => $this->writer->archive($bom, $request->user()?->id)), 200);
    }

    public function destroy(Request $request, Bom $bom): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.boms.manage');

        $this->run(function () use ($bom, $request): Bom {
            $this->writer->delete($bom, $request->user()?->id);

            return $bom;
        });

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        return redirect()->route('manufacturing.boms.index');
    }

    public function whereUsed(Request $request): JsonResponse
    {
        Gate::authorize('manufacturing.boms.view');

        $product = $this->products->findBySku(trim((string) $request->query('sku', '')));

        if ($product === null) {
            return response()->json(['boms' => []]);
        }

        $boms = $this->directory->whereUsed($product->id);
        $products = $this->presenter->productsFor($boms);

        return response()->json(['boms' => array_map(fn ($bom): array => $this->summary($this->presenter->present($bom, $products)), $boms)]);
    }

    /**
     * @param  callable(): Bom  $action
     */
    private function run(callable $action): Bom
    {
        try {
            return $action();
        } catch (InvalidProduction $exception) {
            throw ProductionErrors::toValidation($exception);
        }
    }

    private function saved(Request $request, Bom $bom, int $status): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            $data = $bom->toData();

            return response()->json(['bom' => $this->presenter->present($data, $this->presenter->productsFor([$data]))], $status);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('manufacturing::boms.saved')]);

        return redirect()->route('manufacturing.boms.show', $bom);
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

    /**
     * @param  array<string, mixed>  $bom
     * @return array<string, mixed>
     */
    private function summary(array $bom): array
    {
        $bom['lines_count'] = count($bom['lines']);
        unset($bom['lines'], $bom['outputs']);

        return $bom;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function fulfilments(): array
    {
        return array_map(static fn (BomFulfilment $item): array => ['value' => $item->value, 'label' => $item->label()], BomFulfilment::cases());
    }
}
