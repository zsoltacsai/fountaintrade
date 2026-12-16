<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class StoreProductImageRequest extends FormRequest
{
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
            'image' => ['required', 'file'],
        ];
    }
}
