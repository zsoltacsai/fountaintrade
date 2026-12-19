<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PublishSelectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', 'max:10'],
            'product_ids' => ['sometimes', 'array', 'max:500'],
            'product_ids.*' => ['integer', 'min:1'],
            'term' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
