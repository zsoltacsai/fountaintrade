<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class OpenOwnSeriesRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'prefix' => ['required', 'string', 'max:16', 'regex:/^[A-Za-z0-9]{1,16}$/D'],
            'pattern' => ['nullable', 'string', 'max:64'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'sequence_width' => ['nullable', 'integer', 'min:1', 'max:9'],
        ];
    }
}
