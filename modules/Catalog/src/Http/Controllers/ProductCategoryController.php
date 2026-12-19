<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Http\Requests\StoreProductCategoryRequest;
use FountainTrade\Catalog\Http\Requests\UpdateProductCategoryRequest;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Services\ProductCategoryTree;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $archived = $request->boolean('archived');

        $tree = self::tree();
        $categories = ProductCategory::query()
            ->when($archived, static fn ($query) => $query->onlyTrashed())
            ->withCount('products')
            ->get()
            ->map(static fn (ProductCategory $category): array => self::serialize($category, $tree))
            ->sortBy(static fn (array $row): string => mb_strtolower($row['path']).'|'.str_pad((string) $row['id'], 12, '0', STR_PAD_LEFT), SORT_NATURAL)
            ->values()
            ->all();
        $parentOptions = ProductCategory::query()
            ->get(['id', 'name', 'parent_category_id'])
            ->map(static fn (ProductCategory $category): array => ['id' => $category->id, 'parent_category_id' => $category->parent_category_id, 'path' => $tree->pathName($category->id), 'depth' => $tree->depth($category->id)])
            ->sortBy(static fn (array $row): string => mb_strtolower($row['path']), SORT_NATURAL)
            ->values()
            ->all();

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['categories' => $categories]);
        }

        return Inertia::render('catalog/Categories', [
            'categories' => $categories,
            'parentOptions' => $parentOptions,
            'maxDepth' => ProductCategoryTree::MAX_DEPTH,
            'canManage' => Gate::allows('catalog.products.manage'),
            'archived' => $archived,
        ]);
    }

    public function store(StoreProductCategoryRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $category = ProductCategory::query()->create($request->validated());
        $category->loadCount('products');
        $this->recordAudit($request, $category, 'catalog.category.created');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['category' => self::serialize($category, self::tree())], 201);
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
            return response()->json(['category' => self::serialize($category, self::tree())]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.categories.updated', ['name' => $category->name])]);

        return redirect()->route('catalog.categories.index');
    }

    public function destroy(Request $request, ProductCategory $category): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $category->delete();
        $this->recordAudit($request, $category, 'catalog.category.archived');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['archived' => true, 'deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.categories.archived', ['name' => $category->name])]);

        return redirect()->route('catalog.categories.index');
    }

    public function restore(Request $request, ProductCategory $category): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $category->restore();
        $this->recordAudit($request, $category, 'catalog.category.restored');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['restored' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.categories.restored', ['name' => $category->name])]);

        return redirect()->route('catalog.categories.index', ['archived' => 1]);
    }

    private static function tree(): ProductCategoryTree
    {
        return ProductCategoryTree::forTenant((int) (app(TenantContext::class)->currentTenantId() ?? 0));
    }

    /**
     * @return array{id: int, name: string, parent_category_id: int|null, path: string, depth: int, products_count: int, archived: bool}
     */
    private static function serialize(ProductCategory $category, ProductCategoryTree $tree): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'parent_category_id' => $category->parent_category_id,
            'path' => $tree->pathName($category->id),
            'depth' => $tree->depth($category->id),
            'products_count' => $category->products_count,
            'archived' => $category->trashed(),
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
