<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Contracts\ProductUnit;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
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

        if ($ignoreProductId !== null) {
            $sku = $sku->ignore($ignoreProductId);
        }

        return [
            'sku' => ['required', 'string', 'max:64', $sku],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(ProductType::class)],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('catalog_categories', 'id')->where('tenant_id', $tenantId),
            ],
            'brand_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('catalog_brands', 'id')->where('tenant_id', $tenantId),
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
}
