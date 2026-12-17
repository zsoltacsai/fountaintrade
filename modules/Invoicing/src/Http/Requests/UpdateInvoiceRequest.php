<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateInvoiceRequest extends FormRequest
{
    use NormalizesInvoiceInput;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'buyer_name' => ['required', 'string', 'max:255'],
            'buyer_tax_number' => ['nullable', 'string', 'max:32'],
            'buyer_country_code' => ['required', 'string', 'size:2', 'alpha:ascii'],
            'buyer_postal_code' => ['nullable', 'string', 'max:16'],
            'buyer_city' => ['nullable', 'string', 'max:120'],
            'buyer_state' => ['nullable', 'string', 'max:8', 'regex:/^[A-Za-z0-9 .-]+$/'],
            'buyer_address_line' => ['nullable', 'string', 'max:255'],
            'buyer_street' => ['nullable', 'string', 'max:255'],
            'buyer_house_number' => ['nullable', 'string', 'max:32'],
            'buyer_email' => ['nullable', 'string', 'max:255', 'email:rfc'],
            'buyer_eu_vat_number' => ['nullable', 'string', 'max:32', 'regex:/^[A-Z]{2}[0-9A-Z+*.]{2,30}$/'],
            'buyer_taxpayer_status' => ['nullable', 'string', 'in:domestic_taxpayer,other,private_person'],
            'appearance' => ['nullable', 'string', 'in:electronic,paper'],
            'cash_accounting' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
            'invoice_date' => ['nullable', 'date_format:Y-m-d'],
            'fulfillment_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'payment_method' => ['nullable', 'string', 'in:transfer,cash,card'],
            'language_code' => ['nullable', 'string', 'in:hu,en'],
            'currency_code' => ['nullable', 'string', 'size:3', 'alpha:ascii'],
            'exchange_rate' => ['nullable', 'string', 'regex:/^\d{1,8}([.,]\d{1,6})?$/'],
            'exchange_rate_source' => ['nullable', 'string', 'min:3', 'max:48'],
            'exchange_rate_date' => ['nullable', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,3})?$/'],
            'lines.*.unit_price' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
            'lines.*.vat_rate_bp' => ['required', 'integer', 'between:0,10000'],
            'lines.*.unit' => ['nullable', 'string', 'max:32'],
            'lines.*.vat_rate_code' => ['nullable', 'string', 'max:32', 'regex:/^[a-z][a-z0-9_-]*$/'],
        ];
    }
}
