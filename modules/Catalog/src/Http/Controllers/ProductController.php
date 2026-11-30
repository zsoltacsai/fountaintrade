<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Catalog\Http\Requests\StoreProductRequest;
use FountainTrade\Catalog\Http\Requests\UpdateProductRequest;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ProductController
{
    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('catalog.products.view');

        $products = Product::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (Product $product): array => self::serialize($product))
            ->values()
            ->all();

        $types = self::typeOptions();

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['products' => $products, 'types' => $types]);
        }

        return Inertia::render('catalog/Products', [
            'products' => $products,
            'types' => $types,
            'canManage' => Gate::allows('catalog.products.manage'),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        /** @var array{sku: string, name: string, type: string, description?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $product = Product::query()->create([
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'type' => ProductType::from($validated['type']),
            'description' => $validated['description'] ?? null,
            'active' => $validated['active'] ?? true,
        ]);

        event(new ProductCreated(
            tenantId: $this->tenantId(),
            productId: $product->id,
            sku: $product->sku,
            name: $product->name,
            type: $product->type,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['product' => self::serialize($product)], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.created', ['name' => $product->name])]);

        return redirect()->route('catalog.products.index');
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        /** @var array{sku: string, name: string, type: string, description?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $product->fill([
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'type' => ProductType::from($validated['type']),
            'description' => $validated['description'] ?? null,
        ]);

        if (array_key_exists('active', $validated)) {
            $product->active = $validated['active'];
        }

        $product->save();

        event(new ProductUpdated(
            tenantId: $this->tenantId(),
            productId: $product->id,
            sku: $product->sku,
            name: $product->name,
            type: $product->type,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['product' => self::serialize($product)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.updated', ['name' => $product->name])]);

        return redirect()->route('catalog.products.index');
    }

    public function destroy(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $productId = $product->id;
        $sku = $product->sku;
        $name = $product->name;
        $type = $product->type;

        $product->delete();

        event(new ProductDeleted(
            tenantId: $this->tenantId(),
            productId: $productId,
            sku: $sku,
            name: $name,
            type: $type,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.deleted', ['name' => $name])]);

        return redirect()->route('catalog.products.index');
    }

    /**
     * @return array{id: int, sku: string, name: string, type: string, type_label: string, description: string|null, active: bool, updated_at: string|null}
     */
    private static function serialize(Product $product): array
    {
        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'type' => $product->type->value,
            'type_label' => $product->type->label(),
            'description' => $product->description,
            'active' => $product->active,
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function typeOptions(): array
    {
        return array_map(
            static fn (ProductType $type): array => ['value' => $type->value, 'label' => $type->label()],
            ProductType::cases(),
        );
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
