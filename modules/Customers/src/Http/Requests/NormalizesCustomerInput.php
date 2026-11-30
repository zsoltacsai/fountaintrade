<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Http\Requests;

trait NormalizesCustomerInput
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => $this->trimmed('name'),
            'email' => $this->normalizedEmail(),
            'phone' => $this->nullableTrimmed('phone'),
            'tax_number' => $this->nullableTrimmed('tax_number'),
            'country_code' => $this->normalizedCountryCode(),
            'postal_code' => $this->nullableTrimmed('postal_code'),
            'city' => $this->nullableTrimmed('city'),
            'address_line' => $this->nullableTrimmed('address_line'),
            'notes' => $this->nullableTrimmed('notes'),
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

    private function normalizedEmail(): ?string
    {
        $email = $this->nullableTrimmed('email');

        return $email === null ? null : mb_strtolower($email);
    }

    private function normalizedCountryCode(): ?string
    {
        $country = $this->nullableTrimmed('country_code');

        return $country === null ? null : mb_strtoupper($country);
    }
}
