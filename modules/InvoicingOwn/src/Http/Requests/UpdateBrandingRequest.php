<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateBrandingRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'footer_text' => ['nullable', 'string', 'max:'.(int) config('invoicing-own.branding.footer_max_length')],
            'default_appearance' => ['required', Rule::in(['electronic', 'paper'])],
        ];
    }
}
