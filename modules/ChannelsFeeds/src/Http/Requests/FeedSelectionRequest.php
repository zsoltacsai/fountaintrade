<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class FeedSelectionRequest extends FormRequest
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
            'action' => ['required', 'string', 'max:8'],
            'product_ids' => ['sometimes', 'array', 'max:500'],
            'product_ids.*' => ['integer', 'min:1'],
            'term' => ['sometimes', 'nullable', 'string', 'max:120'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
