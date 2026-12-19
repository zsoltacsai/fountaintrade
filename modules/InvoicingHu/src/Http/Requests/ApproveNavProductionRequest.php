<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ApproveNavProductionRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'confirmation' => ['required', 'string', 'max:255'],
            'current_password' => ['required', 'string', 'max:255'],
        ];
    }
}
