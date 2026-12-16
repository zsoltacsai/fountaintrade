<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SubmitNavKeysRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
            'tax_number' => ['required', 'regex:/^[0-9]{8}$/D'],
            'signing_key' => ['required', 'string', 'max:128'],
            'exchange_key' => ['required', 'string', 'size:16'],
            'current_password' => ['required', 'string', 'max:255'],
        ];
    }
}
