<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use Closure;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Contracts\ProductUnit;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

final readonly class ProductRules
{
    public function __construct(private TenantContext $tenants) {}

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(int|string|null $ignoreProductId = null): array
    {
        $tenantId = (int) ($this->tenants->currentTenantId() ?? 0);

        $sku = Rule::unique('catalog_products', 'sku')->where('tenant_id', $tenantId);
        $currentCategoryId = null;
        $currentBrandId = null;

        if ($ignoreProductId !== null) {
            $sku = $sku->ignore($ignoreProductId);
            $current = Product::query()->whereKey($ignoreProductId)->first(['category_id', 'brand_id']);
            $currentCategoryId = $current?->category_id;
            $currentBrandId = $current?->brand_id;
        }

        return [
            'sku' => ['required', 'string', 'max:64', $sku],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(ProductType::class)],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('catalog_categories', 'id')->where($this->reference($tenantId, $currentCategoryId)),
            ],
            'brand_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('catalog_brands', 'id')->where($this->reference($tenantId, $currentBrandId)),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'active' => ['sometimes', 'boolean'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:'.ProductUnit::MAX_LENGTH],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:64'],
            'secondary_barcodes' => ['sometimes', 'nullable', 'array', 'max:20'],
            'secondary_barcodes.*' => ['string', 'max:64'],
            'sale_price_net' => ['sometimes', 'nullable', 'string', 'max:32'],
            'sale_price_gross' => ['sometimes', 'nullable', 'string', 'max:32'],
            'purchase_price_net' => ['sometimes', 'nullable', 'string', 'max:32'],
            'vat_rate_code' => ['sometimes', 'nullable', 'string', 'max:32'],
        ];
    }

    private function reference(int $tenantId, ?int $currentId): Closure
    {
        return static function (Builder $query) use ($tenantId, $currentId): void {
            $query->where('tenant_id', $tenantId)->where(static function (Builder $archived) use ($currentId): void {
                $archived->whereNull('deleted_at');

                if ($currentId !== null) {
                    $archived->orWhere('id', $currentId);
                }
            });
        };
    }
}
