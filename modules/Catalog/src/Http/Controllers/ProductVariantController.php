<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Events\ProductVariantCreated;
use FountainTrade\Catalog\Events\ProductVariantDeleted;
use FountainTrade\Catalog\Events\ProductVariantUpdated;
use FountainTrade\Catalog\Http\Requests\StoreProductVariantRequest;
use FountainTrade\Catalog\Http\Requests\UpdateProductVariantRequest;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductVariant;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ProductVariantController
{
    public function index(Request $request, Product $product): InertiaResponse|JsonResponse
    {
        Gate::authorize('catalog.products.view');

        $product->loadCount('variants');

        $variants = $product->variants()
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (ProductVariant $variant): array => self::serialize($variant))
            ->values()
            ->all();

        $payload = [
            'product' => self::serializeProduct($product),
            'variants' => $variants,
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('catalog/ProductVariants', [
            ...$payload,
            'canManage' => Gate::allows('catalog.products.manage'),
        ]);
    }

    public function store(StoreProductVariantRequest $request, Product $product): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        /** @var array{sku: string, name: string, size?: string|null, color?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $variant = $product->variants()->create([
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'size' => $validated['size'] ?? null,
            'color' => $validated['color'] ?? null,
            'active' => $validated['active'] ?? true,
        ]);

        event(new ProductVariantCreated(
            tenantId: $this->tenantId(),
            productId: $product->id,
            variantId: $variant->id,
            sku: $variant->sku,
            name: $variant->name,
            size: $variant->size,
            color: $variant->color,
            active: $variant->active,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['variant' => self::serialize($variant)], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.variants.created', ['name' => $variant->name])]);

        return redirect()->route('catalog.products.variants.index', ['product' => $product->id]);
    }

    public function update(UpdateProductVariantRequest $request, Product $product, ProductVariant $variant): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');
        $this->assertVariantBelongsToProduct($product, $variant);

        /** @var array{sku: string, name: string, size?: string|null, color?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $variant->fill([
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'size' => $validated['size'] ?? null,
            'color' => $validated['color'] ?? null,
        ]);

        if (array_key_exists('active', $validated)) {
            $variant->active = $validated['active'];
        }

        $variant->save();

        event(new ProductVariantUpdated(
            tenantId: $this->tenantId(),
            productId: $product->id,
            variantId: $variant->id,
            sku: $variant->sku,
            name: $variant->name,
            size: $variant->size,
            color: $variant->color,
            active: $variant->active,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['variant' => self::serialize($variant)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.variants.updated', ['name' => $variant->name])]);

        return redirect()->route('catalog.products.variants.index', ['product' => $product->id]);
    }

    public function destroy(Request $request, Product $product, ProductVariant $variant): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');
        $this->assertVariantBelongsToProduct($product, $variant);

        $variantId = $variant->id;
        $sku = $variant->sku;
        $name = $variant->name;
        $size = $variant->size;
        $color = $variant->color;
        $active = $variant->active;

        $variant->delete();

        event(new ProductVariantDeleted(
            tenantId: $this->tenantId(),
            productId: $product->id,
            variantId: $variantId,
            sku: $sku,
            name: $name,
            size: $size,
            color: $color,
            active: $active,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.variants.deleted', ['name' => $name])]);

        return redirect()->route('catalog.products.variants.index', ['product' => $product->id]);
    }

    /**
     * @return array{id: int, sku: string, name: string, product_id: int, size: string|null, color: string|null, active: bool, updated_at: string|null}
     */
    private static function serialize(ProductVariant $variant): array
    {
        return [
            'id' => $variant->id,
            'sku' => $variant->sku,
            'name' => $variant->name,
            'product_id' => $variant->product_id,
            'size' => $variant->size,
            'color' => $variant->color,
            'active' => $variant->active,
            'updated_at' => $variant->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{id: int, sku: string, name: string, variants_count: int}
     */
    private static function serializeProduct(Product $product): array
    {
        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'variants_count' => $product->variants_count,
        ];
    }

    private function assertVariantBelongsToProduct(Product $product, ProductVariant $variant): void
    {
        abort_unless($variant->product_id === $product->id, 404);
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
