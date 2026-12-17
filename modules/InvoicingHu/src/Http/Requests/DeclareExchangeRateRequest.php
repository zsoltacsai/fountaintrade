<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class DeclareExchangeRateRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'basis' => ['required', 'string', 'in:mnb,ecb,manual'],
            'notified_on' => ['required_if:basis,mnb,ecb', 'nullable', 'date_format:Y-m-d'],
            'declaration_confirmed' => ['accepted_if:basis,mnb,ecb'],
        ];
    }
}
