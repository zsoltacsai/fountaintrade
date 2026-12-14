<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use FountainTrade\Channels\Services\ProductLinks;
use Illuminate\Foundation\Http\FormRequest;

final class ProductSearchRequest extends FormRequest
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
            'term' => ['required', 'string', 'min:1', 'max:'.ProductLinks::MAX_TERM_LENGTH],
        ];
    }
}
