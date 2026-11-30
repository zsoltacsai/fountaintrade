<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Http\Requests\StoreProductCategoryRequest;
use FountainTrade\Catalog\Http\Requests\UpdateProductCategoryRequest;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductCategory;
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

final class ProductCategoryController
{
    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('catalog.products.view');

        $categories = ProductCategory::query()
            ->withCount('products')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (ProductCategory $category): array => self::serialize($category))
            ->values()
            ->all();

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['categories' => $categories]);
        }

        return Inertia::render('catalog/Categories', [
            'categories' => $categories,
            'canManage' => Gate::allows('catalog.products.manage'),
        ]);
    }

    public function store(StoreProductCategoryRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $category = ProductCategory::query()->create($request->validated());
        $category->loadCount('products');
        $this->recordAudit($request, $category, 'catalog.category.created');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['category' => self::serialize($category)], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.categories.created', ['name' => $category->name])]);

        return redirect()->route('catalog.categories.index');
    }

    public function update(UpdateProductCategoryRequest $request, ProductCategory $category): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $category->update($request->validated());
        $category->loadCount('products');
        $this->recordAudit($request, $category, 'catalog.category.updated');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['category' => self::serialize($category)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.categories.updated', ['name' => $category->name])]);

        return redirect()->route('catalog.categories.index');
    }

    public function destroy(Request $request, ProductCategory $category): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        DB::transaction(function () use ($category): void {
            Product::query()->where('category_id', $category->id)->update(['category_id' => null]);
            $category->delete();
        });
        $this->recordAudit($request, $category, 'catalog.category.deleted');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.categories.deleted', ['name' => $category->name])]);

        return redirect()->route('catalog.categories.index');
    }

    /**
     * @return array{id: int, name: string, products_count: int}
     */
    private static function serialize(ProductCategory $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'products_count' => $category->products_count,
        ];
    }

    private function recordAudit(Request $request, ProductCategory $category, string $action): void
    {
        try {
            $actor = $request->user();

            app(AuditLog::class)->record(new AuditEntry(
                action: $action,
                tenantId: (int) (app(TenantContext::class)->currentTenantId() ?? 0),
                actorId: $actor instanceof User ? $actor->id : null,
                actorType: $actor instanceof User ? $actor::class : null,
                subjectType: 'catalog_category',
                subjectId: $category->id,
                context: ['category_id' => $category->id, 'name' => $category->name],
                occurredAt: now()->toImmutable(),
            ));
        } catch (Throwable $exception) {
            app(LoggerInterface::class)->error('catalog.category.audit_failed', [
                'action' => $action,
                'error' => $exception::class,
            ]);
        }
    }
}
