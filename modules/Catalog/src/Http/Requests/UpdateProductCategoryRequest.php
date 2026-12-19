<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Requests;

use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Services\ProductCategoryTree;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class UpdateProductCategoryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        if (is_string($name)) {
            $this->merge(['name' => trim($name)]);
        }
    }

    public function authorize(): bool
    {
        return Gate::allows('catalog.products.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('catalog_categories', 'name')
                    ->where('tenant_id', $this->currentTenantId())
                    ->ignore($this->route('category')),
            ],
            'parent_category_id' => ['sometimes', ...ProductCategoryTree::parentRules($this->categoryId(), $this->currentTenantId())],
        ];
    }

    private function categoryId(): ?int
    {
        $category = $this->route('category');

        return $category instanceof ProductCategory ? $category->id : null;
    }

    private function currentTenantId(): int
    {
        return (int) (app(TenantContext::class)->currentTenantId() ?? 0);
    }
}
