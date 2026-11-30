<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Requests;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateProductRequest extends FormRequest
{
    use NormalizesProductInput;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return [
            'sku' => [
                'required',
                'string',
                'max:64',
                Rule::unique('catalog_products', 'sku')
                    ->where('tenant_id', $this->currentTenantId())
                    ->ignore($product?->getKey()),
            ],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(ProductType::class)],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('catalog_categories', 'id')->where('tenant_id', $this->currentTenantId()),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
