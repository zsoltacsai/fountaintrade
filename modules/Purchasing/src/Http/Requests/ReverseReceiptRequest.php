<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ReverseReceiptRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $reason = $this->input('reason');

        $this->merge([
            'reason' => is_string($reason) ? trim($reason) : $reason,
        ]);
    }

    public function authorize(): bool
    {
        return Gate::allows('purchasing.receipts.reverse');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
