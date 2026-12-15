<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class LookupBarcodeRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:64'],
            'location_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
