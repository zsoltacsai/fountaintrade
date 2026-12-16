<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class StoreReceiptRequest extends FormRequest
{
    use NormalizesPurchaseLines;
    use NormalizesReceiptHeader;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'lines' => $this->normalizedLines(),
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
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'location_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
            ...$this->headerRules(false),
            ...$this->lineRules(),
        ];
    }
}
