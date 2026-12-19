<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class FeedScopeRequest extends FormRequest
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
            'scope' => ['required', 'string', 'max:8'],
            'category_ids' => ['sometimes', 'array', 'max:100'],
            'category_ids.*' => ['integer', 'min:1'],
        ];
    }
}
