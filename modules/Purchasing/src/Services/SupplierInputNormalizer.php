<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Services;

final readonly class SupplierInputNormalizer
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalize(array $input): array
    {
        return [
            'name' => $this->name($input['name'] ?? null),
            'tax_number' => $this->nullableTrimmed($input['tax_number'] ?? null),
            'email' => $this->email($input['email'] ?? null),
            'phone' => $this->nullableTrimmed($input['phone'] ?? null),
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

    public static function squashed(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    public static function nameKey(?string $name): ?string
    {
        $key = $name === null ? '' : mb_strtolower(self::squashed($name));

        return $key === '' ? null : $key;
    }

    private function name(mixed $value): mixed
    {
        return is_string($value) ? self::squashed($value) : $value;
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function email(mixed $value): ?string
    {
        $email = $this->nullableTrimmed($value);

        return $email === null ? null : mb_strtolower($email);
    }

    private function countryCode(mixed $value): ?string
    {
        $country = $this->nullableTrimmed($value);

        return $country === null ? null : mb_strtoupper($country);
    }
}
