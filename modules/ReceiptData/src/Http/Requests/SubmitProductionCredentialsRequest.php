<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SubmitProductionCredentialsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
            'tax_number' => ['required', 'string', 'max:20'],
            'signing_key' => ['required', 'string', 'max:128'],
            'exchange_key' => ['required', 'string', 'max:64'],
            'current_password' => ['required', 'string', 'max:255'],
        ];
    }
}
