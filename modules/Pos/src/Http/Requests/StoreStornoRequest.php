<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use FountainTrade\Pos\Contracts\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreStornoRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'refund_method' => is_string($this->input('refund_method')) && trim((string) $this->input('refund_method')) !== ''
                ? trim((string) $this->input('refund_method'))
                : null,
            'reason' => is_string($this->input('reason')) && trim((string) $this->input('reason')) !== ''
                ? trim((string) $this->input('reason'))
                : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'refund_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
