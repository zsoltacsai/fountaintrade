<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use FountainTrade\Pos\Contracts\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreReturnRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines');

        if (is_array($lines)) {
            $lines = array_map(static function (mixed $line): mixed {
                if (! is_array($line)) {
                    return $line;
                }

                return [
                    'sale_line_id' => $line['sale_line_id'] ?? null,
                    'quantity' => is_string($line['quantity'] ?? null) ? trim($line['quantity']) : ($line['quantity'] ?? null),
                ];
            }, $lines);
        }

        $this->merge([
            'lines' => $lines,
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
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.sale_line_id' => ['required', 'integer', 'min:1'],
            'lines.*.quantity' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,3})?$/'],
        ];
    }
}
