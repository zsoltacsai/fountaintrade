<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class FeedPromotionRequest extends FormRequest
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
            'price' => ['required', 'string', 'max:32'],
            'starts_at' => ['nullable', 'string', 'max:40'],
            'ends_at' => ['nullable', 'string', 'max:40'],
        ];
    }
}
