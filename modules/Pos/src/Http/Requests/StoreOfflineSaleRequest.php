<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Models\Device;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreOfflineSaleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'lines' => SaleLinePayload::normalize($this->input('lines')),
            'cash_received' => is_string($this->input('cash_received')) ? trim((string) $this->input('cash_received')) : $this->input('cash_received'),
            'note' => is_string($this->input('note')) && trim((string) $this->input('note')) !== '' ? trim((string) $this->input('note')) : null,
            'receipt_email' => $this->usableReceiptEmail($this->input('receipt_email')),
        ]);
    }

    private function usableReceiptEmail(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $address = trim($value);

        if ($address === '' || mb_strlen($address) > 190 || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return $address;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...SaleLinePayload::rules(),
            'client_uuid' => ['required', 'uuid'],
            'device_sequence' => ['required', 'integer', 'min:1'],
            'receipt_number' => ['required', 'string', 'regex:/^FT-D\d{2,}-\d{6,9}$/'],
            'receipt_token' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
            'device_completed_at' => ['required', 'date'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'cash_received' => [
                'nullable',
                'required_if:payment_method,'.PaymentMethod::Cash->value,
                'string',
                'max:16',
                'regex:/^\d{1,9}([.,]\d{1,2})?$/',
            ],
            'note' => ['nullable', 'string', 'max:500'],
            'receipt_email' => ['nullable', 'string', 'email:rfc', 'max:190'],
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
