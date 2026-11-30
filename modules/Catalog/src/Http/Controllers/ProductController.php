<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Catalog\Events\ProductDeleted;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Catalog\Events\ProductVariantDeleted;
use FountainTrade\Catalog\Http\Requests\StoreProductRequest;
use FountainTrade\Catalog\Http\Requests\UpdateProductRequest;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Models\ProductVariant;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ProductController
{
    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('catalog.products.view');

        $products = Product::query()
            ->with('category')
            ->withCount('variants')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (Product $product): array => self::serialize($product))
            ->values()
            ->all();

        $types = self::typeOptions();
        $categories = ProductCategory::query()->orderBy('name')->get(['id', 'name']);

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['products' => $products, 'types' => $types, 'categories' => $categories]);
        }

        return Inertia::render('catalog/Products', [
            'products' => $products,
            'types' => $types,
            'categories' => $categories,
            'canManage' => Gate::allows('catalog.products.manage'),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        /** @var array{sku: string, name: string, type: string, category_id?: int|null, description?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $product = Product::query()->create([
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'type' => ProductType::from($validated['type']),
            'category_id' => $validated['category_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'active' => $validated['active'] ?? true,
        ]);

        $product->load('category');
        $product->loadCount('variants');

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

        /** @var array{sku: string, name: string, type: string, category_id?: int|null, description?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $product->fill([
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'type' => ProductType::from($validated['type']),
            'description' => $validated['description'] ?? null,
        ]);

        if (array_key_exists('category_id', $validated)) {
            $product->category_id = $validated['category_id'];
        }

        if (array_key_exists('active', $validated)) {
            $product->active = $validated['active'];
        }

        $product->save();
        $product->load('category');
        $product->loadCount('variants');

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
        $tenantId = $this->tenantId();
        $actorId = $this->actorId($request);
        $occurredAt = now()->toImmutable();

        $variantEvents = $product->variants()
            ->orderBy('id')
            ->get()
            ->map(static fn (ProductVariant $variant): ProductVariantDeleted => new ProductVariantDeleted(
                tenantId: $tenantId,
                productId: $product->id,
                variantId: $variant->id,
                sku: $variant->sku,
                name: $variant->name,
                size: $variant->size,
                color: $variant->color,
                active: $variant->active,
                actorId: $actorId,
                occurredAt: $occurredAt,
            ))
            ->all();

        DB::transaction(static function () use ($product): void {
            $product->delete();
        });

        event(new ProductDeleted(
            tenantId: $tenantId,
            productId: $productId,
            sku: $sku,
            name: $name,
            type: $type,
            actorId: $actorId,
            occurredAt: $occurredAt,
        ));

        foreach ($variantEvents as $variantEvent) {
            event($variantEvent);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.deleted', ['name' => $name])]);

        return redirect()->route('catalog.products.index');
    }

    /**
     * @return array{id: int, sku: string, name: string, type: string, type_label: string, category_id: int|null, category_name: string|null, description: string|null, active: bool, variants_count: int, updated_at: string|null}
     */
    private static function serialize(Product $product): array
    {
        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'type' => $product->type->value,
            'type_label' => $product->type->label(),
            'category_id' => $product->category_id,
            'category_name' => $product->category?->name,
            'description' => $product->description,
            'active' => $product->active,
            'variants_count' => $product->variants_count,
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
