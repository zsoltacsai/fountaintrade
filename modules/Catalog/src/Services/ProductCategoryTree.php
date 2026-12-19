<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use Closure;
use FountainTrade\Catalog\Models\ProductCategory;
use Illuminate\Validation\Rule;

final readonly class ProductCategoryTree
{
    public const MAX_DEPTH = 4;

    /**
     * @param  array<int, array{name: string, parent: int|null}>  $nodes
     */
    public function __construct(private array $nodes) {}

    public static function forTenant(int $tenantId): self
    {
        $nodes = [];

        foreach (ProductCategory::query()->withTrashed()->where('tenant_id', $tenantId)->get(['id', 'name', 'parent_category_id']) as $category) {
            $nodes[$category->id] = ['name' => $category->name, 'parent' => $category->parent_category_id];
        }

        return new self($nodes);
    }

    /**
     * @return list<int>
     */
    public function chain(int $id): array
    {
        $chain = [];
        $current = $id;

        while (isset($this->nodes[$current]) && ! in_array($current, $chain, true) && count($chain) < self::MAX_DEPTH) {
            $chain[] = $current;
            $current = $this->nodes[$current]['parent'] ?? 0;
        }

        return array_reverse($chain);
    }

    public function name(int $id): ?string
    {
        return $this->nodes[$id]['name'] ?? null;
    }

    public function pathName(int $id): string
    {
        return implode(' › ', array_map(fn (int $nodeId): string => $this->name($nodeId) ?? '', $this->chain($id)));
    }

    public function depth(int $id): int
    {
        return count($this->chain($id));
    }

    public function height(int $id): int
    {
        return $this->heightOf($id, []);
    }

    public function isDescendantOf(int $id, int $ancestorId): bool
    {
        return in_array($ancestorId, $this->chain($id), true) && $id !== $ancestorId;
    }

    public function rejection(?int $categoryId, int $parentId): ?string
    {
        if ($categoryId !== null && ($parentId === $categoryId || $this->isDescendantOf($parentId, $categoryId))) {
            return 'parent_cycle';
        }

        $below = $categoryId === null ? 1 : $this->height($categoryId);

        return $this->depth($parentId) + $below > self::MAX_DEPTH ? 'parent_too_deep' : null;
    }

    /**
     * @return list<mixed>
     */
    public static function parentRules(?int $categoryId, int $tenantId): array
    {
        return [
            'nullable',
            'integer',
            Rule::exists('catalog_categories', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at'),
            static function (string $attribute, mixed $value, Closure $fail) use ($categoryId, $tenantId): void {
                if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                    return;
                }

                $reason = self::forTenant($tenantId)->rejection($categoryId, (int) $value);

                if ($reason === 'parent_cycle') {
                    $fail(__('catalog::products.categories.errors.parent_cycle'));
                }

                if ($reason === 'parent_too_deep') {
                    $fail(__('catalog::products.categories.errors.parent_too_deep'));
                }
            },
        ];
    }

    /**
     * @param  array<int, true>  $visiting
     */
    private function heightOf(int $id, array $visiting): int
    {
        if (isset($visiting[$id])) {
            return 0;
        }

        $visiting[$id] = true;
        $deepest = 0;

        foreach ($this->nodes as $childId => $node) {
            if ($node['parent'] === $id) {
                $deepest = max($deepest, $this->heightOf($childId, $visiting));
            }
        }

        return 1 + $deepest;
    }
}
