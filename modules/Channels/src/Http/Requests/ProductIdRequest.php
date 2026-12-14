<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ProductIdRequest extends FormRequest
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
            'product_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
