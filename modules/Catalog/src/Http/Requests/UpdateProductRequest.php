<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Requests;

use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\ProductRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class UpdateProductRequest extends FormRequest
{
    use NormalizesProductInput;

    public function authorize(): bool
    {
        return Gate::allows('catalog.products.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return app(ProductRules::class)->rules($product?->getKey());
    }
}
