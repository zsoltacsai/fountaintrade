<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

final readonly class CustomerInputNormalizer
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalize(array $input): array
    {
        return [
            'name' => $this->trimmed($input['name'] ?? null),
            'email' => $this->email($input['email'] ?? null),
            'phone' => $this->nullableTrimmed($input['phone'] ?? null),
            'tax_number' => $this->nullableTrimmed($input['tax_number'] ?? null),
            'country_code' => $this->countryCode($input['country_code'] ?? null),
            'postal_code' => $this->nullableTrimmed($input['postal_code'] ?? null),
            'city' => $this->nullableTrimmed($input['city'] ?? null),
            'address_line' => $this->nullableTrimmed($input['address_line'] ?? null),
            'notes' => $this->nullableTrimmed($input['notes'] ?? null),
        ];
    }

    public static function taxNumberKey(?string $taxNumber): ?string
    {
        if ($taxNumber === null) {
            return null;
        }

        $stripped = preg_replace('/[\s\x{00A0}\-\x{2010}-\x{2015}]+/u', '', $taxNumber);

        return mb_strtoupper(is_string($stripped) ? $stripped : $taxNumber);
    }

    public static function emailKey(?string $email): ?string
    {
        $trimmed = $email === null ? '' : mb_strtolower(trim($email));

        return $trimmed === '' ? null : $trimmed;
    }

    private function trimmed(mixed $value): mixed
    {
        $text = $this->textual($value);

        return is_string($text) ? trim($text) : $text;
    }

    private function nullableTrimmed(mixed $value): mixed
    {
        $text = $this->textual($value);

        if (! is_string($text)) {
            return $text;
        }

        $trimmed = trim($text);

        return $trimmed === '' ? null : $trimmed;
    }

    private function textual(mixed $value): mixed
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < 1.0E+15) {
            return (string) (int) $value;
        }

        return $value;
    }

    private function email(mixed $value): mixed
    {
        $email = $this->nullableTrimmed($value);

        return is_string($email) ? mb_strtolower($email) : $email;
    }

    private function countryCode(mixed $value): mixed
    {
        $country = $this->nullableTrimmed($value);

        return is_string($country) ? mb_strtoupper($country) : $country;
    }
}
