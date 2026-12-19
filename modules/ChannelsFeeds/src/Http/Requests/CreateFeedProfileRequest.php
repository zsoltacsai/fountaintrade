<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CreateFeedProfileRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'locale' => ['required', 'string', 'max:2'],
            'currency_code' => ['required', 'string', 'max:3'],
            'link_template' => ['required', 'string', 'max:500'],
            'image_template' => ['required', 'string', 'max:500'],
            'only_in_stock' => ['sometimes', 'boolean'],
            'scope' => ['sometimes', 'string', 'max:8'],
            'format' => ['sometimes', 'string', 'max:24'],
            'default_brand' => ['nullable', 'string', 'max:200'],
            'additional_image_template' => ['nullable', 'string', 'max:500'],
            'additional_image_count' => ['nullable', 'integer', 'min:0', 'max:9'],
            'shipping_delay_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ];
    }
}
