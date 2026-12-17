<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Http\Requests;

use Illuminate\Contracts\Validation\Validator;

trait NormalizesInvoiceInput
{
    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines');

        if (is_array($lines)) {
            $lines = array_map(static fn (mixed $line): mixed => is_array($line) ? [
                'description' => is_string($line['description'] ?? null) ? trim($line['description']) : null,
                'quantity' => is_string($line['quantity'] ?? null) ? trim($line['quantity']) : ($line['quantity'] ?? null),
                'unit_price' => is_string($line['unit_price'] ?? null) ? trim($line['unit_price']) : ($line['unit_price'] ?? null),
                'vat_rate_bp' => $line['vat_rate_bp'] ?? null,
                'unit' => is_string($line['unit'] ?? null) ? trim($line['unit']) : ($line['unit'] ?? null),
                'vat_rate_code' => is_string($line['vat_rate_code'] ?? null) ? trim($line['vat_rate_code']) : ($line['vat_rate_code'] ?? null),
            ] : $line, $lines);
        }

        $languageCode = $this->nullableTrimmed('language_code');

        $normalized = [
            'buyer_name' => $this->trimmed('buyer_name'),
            'buyer_tax_number' => $this->nullableTrimmed('buyer_tax_number'),
            'buyer_country_code' => $this->countryCode(),
            'buyer_postal_code' => $this->nullableTrimmed('buyer_postal_code'),
            'buyer_city' => $this->nullableTrimmed('buyer_city'),
            'buyer_state' => $this->upperTrimmed('buyer_state'),
            'buyer_address_line' => $this->nullableTrimmed('buyer_address_line'),
            'buyer_street' => $this->nullableTrimmed('buyer_street'),
            'buyer_house_number' => $this->nullableTrimmed('buyer_house_number'),
            'buyer_email' => $this->nullableTrimmed('buyer_email'),
            'buyer_eu_vat_number' => $this->upperTrimmed('buyer_eu_vat_number'),
            'buyer_taxpayer_status' => $this->nullableTrimmed('buyer_taxpayer_status'),
            'note' => $this->nullableTrimmed('note'),
            'lines' => $lines,
        ];

        foreach (['invoice_date', 'fulfillment_date', 'due_date', 'payment_method', 'appearance'] as $field) {
            if ($this->exists($field)) {
                $normalized[$field] = $this->nullableTrimmed($field);
            }
        }

        foreach (['currency_code', 'exchange_rate', 'exchange_rate_source', 'exchange_rate_date'] as $field) {
            if ($this->exists($field)) {
                $value = $this->nullableTrimmed($field);
                $normalized[$field] = match (true) {
                    ! is_string($value) => $value,
                    $field === 'currency_code' => strtoupper($value),
                    $field === 'exchange_rate' => str_replace(',', '.', $value),
                    default => $value,
                };
            }
        }

        if ($this->exists('language_code')) {
            $normalized['language_code'] = $languageCode === null ? null : mb_strtolower($languageCode);
        }

        $this->merge($normalized);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $fulfillmentDate = $this->input('fulfillment_date');
            $dueDate = $this->input('due_date');

            if ($validator->errors()->isEmpty() && is_string($fulfillmentDate) && is_string($dueDate) && $dueDate < $fulfillmentDate) {
                $validator->errors()->add('due_date', __('invoicing::invoicing.errors.due_date_before_fulfillment'));
            }
        });
    }

    private function trimmed(string $key): mixed
    {
        $value = $this->input($key);

        return is_string($value) ? trim($value) : $value;
    }

    private function nullableTrimmed(string $key): ?string
    {
        $value = $this->input($key);

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function countryCode(): ?string
    {
        return $this->upperTrimmed('buyer_country_code');
    }

    private function upperTrimmed(string $key): ?string
    {
        $value = $this->nullableTrimmed($key);

        return $value === null ? null : mb_strtoupper($value);
    }
}
