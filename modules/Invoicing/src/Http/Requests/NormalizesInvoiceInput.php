<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Http\Requests;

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
            ] : $line, $lines);
        }

        $this->merge([
            'buyer_name' => $this->trimmed('buyer_name'),
            'buyer_tax_number' => $this->nullableTrimmed('buyer_tax_number'),
            'buyer_country_code' => $this->countryCode(),
            'buyer_postal_code' => $this->nullableTrimmed('buyer_postal_code'),
            'buyer_city' => $this->nullableTrimmed('buyer_city'),
            'buyer_address_line' => $this->nullableTrimmed('buyer_address_line'),
            'note' => $this->nullableTrimmed('note'),
            'lines' => $lines,
        ]);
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
        $code = $this->nullableTrimmed('buyer_country_code');

        return $code === null ? null : mb_strtoupper($code);
    }
}
