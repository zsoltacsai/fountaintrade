<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ReceiveOrderRequest extends FormRequest
{
    use NormalizesPurchaseLines;
    use NormalizesReceiptHeader;

    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines');

        $this->merge([
            'lines' => is_array($lines) ? array_map(static fn (mixed $line): mixed => is_array($line) ? [
                'order_line_id' => $line['order_line_id'] ?? null,
                'quantity' => is_string($line['quantity'] ?? null) ? trim($line['quantity']) : ($line['quantity'] ?? null),
            ] : $line, $lines) : $lines,
            'note' => $this->normalizedNote(),
            'idempotency_key' => $this->normalizedIdempotencyKey(),
            'delivery_note_number' => $this->normalizedDeliveryNote(),
            'delivery_note_override_reason' => $this->normalizedDeliveryNoteOverride(),
        ]);
    }

    public function authorize(): bool
    {
        return Gate::allows('purchasing.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:500'],
            ...$this->headerRules(true),
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.order_line_id' => ['required', 'integer', 'min:1'],
            'lines.*.quantity' => ['required', 'string', 'max:16', 'regex:/^(?!0+(?:[.,]0+)?$)\d{1,9}([.,]\d{1,3})?$/'],
        ];
    }
}
