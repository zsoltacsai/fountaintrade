<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class PublishDisplayRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->input('locale') === null) {
            $this->merge(['locale' => 'hu']);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:idle,cart,paid'],
            'locale' => ['required', 'string', 'in:hu,en'],
            'lines' => ['present', 'array', 'max:50'],
            'lines.*.name' => ['required', 'string', 'max:120'],
            'lines.*.quantity' => ['required', 'string', 'max:16'],
            'lines.*.total' => ['required', 'string', 'max:32'],
            'totals' => ['present', 'array'],
            'totals.payable' => ['nullable', 'string', 'max:32'],
            'totals.rounding' => ['nullable', 'string', 'max:32'],
            'totals.received' => ['nullable', 'string', 'max:32'],
            'totals.change' => ['nullable', 'string', 'max:32'],
            'receipt_url' => ['nullable', 'string', 'max:300', 'url:http,https'],
        ];
    }
}
