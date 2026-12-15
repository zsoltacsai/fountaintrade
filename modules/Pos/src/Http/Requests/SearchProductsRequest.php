<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use FountainTrade\Pos\Sales\ProductLookup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SearchProductsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:'.ProductLookup::MIN_TERM_LENGTH, 'max:100'],
            'location_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
