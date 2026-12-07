<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Http\Requests\StoreProductBrandRequest;
use FountainTrade\Catalog\Http\Requests\UpdateProductBrandRequest;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductBrand;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Psr\Log\LoggerInterface;
use Throwable;

final class ProductBrandController
{
    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('catalog.products.view');

        $brands = ProductBrand::query()
            ->withCount('products')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (ProductBrand $brand): array => self::serialize($brand))
            ->values()
            ->all();

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['brands' => $brands]);
        }

        return Inertia::render('catalog/Brands', [
            'brands' => $brands,
            'canManage' => Gate::allows('catalog.products.manage'),
        ]);
    }

    public function store(StoreProductBrandRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $brand = ProductBrand::query()->create($request->validated());
        $brand->loadCount('products');
        $this->recordAudit($request, $brand, 'catalog.brand.created');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['brand' => self::serialize($brand)], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.brands.created', ['name' => $brand->name])]);

        return redirect()->route('catalog.brands.index');
    }

    public function update(UpdateProductBrandRequest $request, ProductBrand $brand): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $brand->update($request->validated());
        $brand->loadCount('products');
        $this->recordAudit($request, $brand, 'catalog.brand.updated');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['brand' => self::serialize($brand)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.brands.updated', ['name' => $brand->name])]);

        return redirect()->route('catalog.brands.index');
    }

    public function destroy(Request $request, ProductBrand $brand): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        DB::transaction(function () use ($brand): void {
            Product::query()->where('brand_id', $brand->id)->update(['brand_id' => null]);
            $brand->delete();
        });
        $this->recordAudit($request, $brand, 'catalog.brand.deleted');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.brands.deleted', ['name' => $brand->name])]);

        return redirect()->route('catalog.brands.index');
    }

    /**
     * @return array{id: int, name: string, products_count: int}
     */
    private static function serialize(ProductBrand $brand): array
    {
        return [
            'id' => $brand->id,
            'name' => $brand->name,
            'products_count' => $brand->products_count,
        ];
    }

    private function recordAudit(Request $request, ProductBrand $brand, string $action): void
    {
        try {
            $actor = $request->user();

            app(AuditLog::class)->record(new AuditEntry(
                action: $action,
                tenantId: (int) (app(TenantContext::class)->currentTenantId() ?? 0),
                actorId: $actor instanceof User ? $actor->id : null,
                actorType: $actor instanceof User ? $actor::class : null,
                subjectType: 'catalog_brand',
                subjectId: $brand->id,
                context: ['brand_id' => $brand->id, 'name' => $brand->name],
                occurredAt: now()->toImmutable(),
            ));
        } catch (Throwable $exception) {
            app(LoggerInterface::class)->error('catalog.brand.audit_failed', [
                'action' => $action,
                'error' => $exception::class,
            ]);
        }
    }
}
