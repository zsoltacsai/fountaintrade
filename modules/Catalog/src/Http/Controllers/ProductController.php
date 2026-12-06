<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Http\Requests\StoreProductRequest;
use FountainTrade\Catalog\Http\Requests\UpdateProductRequest;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Services\ProductDeletion;
use FountainTrade\Catalog\Services\ProductWriter;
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

    public function store(StoreProductRequest $request, ProductWriter $writer): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $product = $writer->create($this->attributes($request), $this->actorId($request));

        $product->load('category');
        $product->loadCount('variants');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['product' => self::serialize($product)], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.created', ['name' => $product->name])]);

        return redirect()->route('catalog.products.index');
    }

    public function update(UpdateProductRequest $request, Product $product, ProductWriter $writer): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $product = $writer->update($product, $this->attributes($request), $this->actorId($request));

        $product->load('category');
        $product->loadCount('variants');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['product' => self::serialize($product)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.updated', ['name' => $product->name])]);

        return redirect()->route('catalog.products.index');
    }

    public function destroy(Request $request, Product $product, ProductDeletion $deletion): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $name = $product->name;

        $deletion->delete($product, $this->actorId($request));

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

    /**
     * @return array{sku: string, name: string, type: ProductType, category_id?: int|null, description?: string|null, active?: bool}
     */
    private function attributes(StoreProductRequest|UpdateProductRequest $request): array
    {
        /** @var array{sku: string, name: string, type: string, category_id?: int|null, description?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        return [...$validated, 'type' => ProductType::from($validated['type'])];
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
