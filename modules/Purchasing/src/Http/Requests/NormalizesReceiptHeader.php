<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

trait NormalizesReceiptHeader
{
    protected function normalizedIdempotencyKey(): ?string
    {
        $key = $this->input('idempotency_key') ?? $this->header('Idempotency-Key');

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    protected function normalizedDeliveryNote(): ?string
    {
        $number = $this->input('delivery_note_number');

        return is_string($number) && trim($number) !== '' ? trim($number) : null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function headerRules(bool $idempotencyRequired): array
    {
        return [
            'idempotency_key' => [$idempotencyRequired ? 'required' : 'nullable', 'string', 'regex:/^[A-Za-z0-9_.:-]{8,64}$/'],
            'delivery_note_number' => ['nullable', 'string', 'max:64'],
        ];
    }
}
