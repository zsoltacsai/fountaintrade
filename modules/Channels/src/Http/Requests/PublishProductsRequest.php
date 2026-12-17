<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use FountainTrade\Channels\Services\ProductPublisher;
use Illuminate\Foundation\Http\FormRequest;

final class PublishProductsRequest extends FormRequest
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
            'product_ids' => ['required', 'array', 'min:1', 'max:'.ProductPublisher::MAX_PER_REQUEST],
            'product_ids.*' => ['integer', 'min:1'],
        ];
    }
}
