<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ListIncomingInvoicesRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'supplier_tax_number' => ['nullable', 'string', 'regex:/^[0-9]{8}$/'],
            'issued_from' => ['nullable', 'date_format:Y-m-d'],
            'issued_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issued_from'],
            'category' => ['nullable', 'string', 'in:normal,storno,modify'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
