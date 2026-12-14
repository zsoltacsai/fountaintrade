<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class DeactivateOwnInvoicerRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['password' => ['required', 'string', 'max:255', 'current_password']];
    }
}
