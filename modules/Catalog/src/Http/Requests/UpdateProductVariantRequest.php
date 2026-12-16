<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Requests;

use FountainTrade\Catalog\Models\ProductVariant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class UpdateProductVariantRequest extends FormRequest
{
    use NormalizesProductVariantInput;

    public function authorize(): bool
    {
        return Gate::allows('catalog.products.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var ProductVariant|null $variant */
        $variant = $this->route('variant');

        return [
            'sku' => [
                'required',
                'string',
                'max:64',
                Rule::unique('catalog_product_variants', 'sku')
                    ->where('tenant_id', $this->currentTenantId())
                    ->ignore($variant?->getKey()),
            ],
            'name' => ['required', 'string', 'max:120'],
            'size' => ['nullable', 'string', 'max:64'],
            'color' => ['nullable', 'string', 'max:64'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
