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

        if (! is_string($number)) {
            return null;
        }

        $normalized = trim((string) preg_replace('/\s+/u', ' ', $number));

        return $normalized !== '' ? $normalized : null;
    }

    protected function normalizedDeliveryNoteOverride(): ?string
    {
        $reason = $this->input('delivery_note_override_reason');

        return is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function headerRules(bool $idempotencyRequired): array
    {
        return [
            'idempotency_key' => [$idempotencyRequired ? 'required' : 'nullable', 'string', 'regex:/^[A-Za-z0-9_.:-]{8,64}$/'],
            'delivery_note_number' => ['nullable', 'string', 'max:64'],
            'delivery_note_override_reason' => ['nullable', 'string', 'min:3', 'max:500'],
        ];
    }
}
