<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Models\Device;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreOfflineReturnRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines');

        $this->merge([
            'lines' => is_array($lines) ? array_map(static fn (mixed $line): mixed => is_array($line) ? [
                'line_no' => $line['line_no'] ?? null,
                'quantity' => is_string($line['quantity'] ?? null) ? trim($line['quantity']) : ($line['quantity'] ?? null),
            ] : $line, $lines) : $lines,
            'reason' => is_string($this->input('reason')) && trim((string) $this->input('reason')) !== '' ? trim((string) $this->input('reason')) : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'device_sequence' => ['required', 'integer', 'min:1'],
            'receipt_number' => ['required', 'string', 'regex:/^FT-D\d{2,}-\d{6,9}$/'],
            'device_completed_at' => ['required', 'date'],
            'sale_client_uuid' => ['required', 'uuid'],
            'type' => ['required', 'string', 'in:partial,storno'],
            'refund_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'reason' => ['nullable', 'string', 'max:500'],
            'lines' => ['exclude_unless:type,partial', 'required', 'array', 'min:1', 'max:50'],
            'lines.*.line_no' => ['required', 'integer', 'min:1', 'max:50'],
            'lines.*.quantity' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,3})?$/'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $device = $this->attributes->get('pos.device');

            if ($device instanceof Device && ! str_starts_with((string) $this->input('receipt_number'), $device->receiptPrefix())) {
                $validator->errors()->add('receipt_number', 'The receipt number does not belong to this device.');
            }
        });
    }
}
