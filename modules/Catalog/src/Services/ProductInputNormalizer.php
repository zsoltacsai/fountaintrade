<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Contracts\ProductUnit;
use Normalizer;

final readonly class ProductInputNormalizer
{
    private const array PRICE_FIELDS = ['sale_price_net', 'sale_price_gross', 'purchase_price_net'];

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalize(array $input): array
    {
        $normalized = [
            'sku' => $this->trimmed($input['sku'] ?? null),
            'name' => $this->trimmed($input['name'] ?? null),
            'description' => $this->description($input['description'] ?? null),
        ];

        if (array_key_exists('unit', $input)) {
            $normalized['unit'] = is_string($input['unit']) ? ProductUnit::normalize($input['unit']) : null;
        }

        if (array_key_exists('barcode', $input)) {
            $normalized['barcode'] = $this->barcode($input['barcode']);
        }

        if (array_key_exists('secondary_barcodes', $input)) {
            $normalized['secondary_barcodes'] = $this->secondaryBarcodes($input['secondary_barcodes']);
        }

        foreach (self::PRICE_FIELDS as $field) {
            if (array_key_exists($field, $input)) {
                $normalized[$field] = $this->price($input[$field]);
            }
        }

        if (array_key_exists('vat_rate_code', $input)) {
            $normalized['vat_rate_code'] = is_string($input['vat_rate_code']) && trim($input['vat_rate_code']) !== '' ? mb_strtolower(trim($input['vat_rate_code'])) : null;
        }

        return $normalized;
    }

    public function description(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $description = trim($value);

        return $description === '' ? null : $description;
    }

    public function barcode(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return BarcodeNormalizer::canonical($value) ?? trim($value);
    }

    /**
     * @return list<string>
     */
    public function secondaryBarcodes(mixed $value): array
    {
        $tokens = match (true) {
            is_string($value) => BarcodeNormalizer::split($value),
            is_array($value) => array_values(array_filter(array_map(static fn (mixed $item): ?string => is_string($item) || is_int($item) ? trim((string) $item) : null, $value), static fn (?string $item): bool => $item !== null && $item !== '')),
            default => [],
        };

        return array_map(fn (string $token): string => $this->barcode($token) ?? $token, $tokens);
    }

    public function price(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $stripped = preg_replace('/[\s\x{00A0}]|Ft$|HUF$/iu', '', $value);

        if (! is_string($stripped) || $stripped === '') {
            return null;
        }

        if (preg_match('/^-?\d+,\d{1,6}$/', $stripped) === 1) {
            return str_replace(',', '.', $stripped);
        }

        return $stripped;
    }

    public static function skuKey(string $sku): string
    {
        $trimmed = trim($sku);
        $decomposed = Normalizer::normalize($trimmed, Normalizer::FORM_D);
        $stripped = is_string($decomposed) ? preg_replace('/\p{Mn}+/u', '', $decomposed) : null;

        return mb_strtolower(is_string($stripped) ? $stripped : $trimmed);
    }

    private function trimmed(mixed $value): mixed
    {
        return is_string($value) ? trim($value) : $value;
    }
}
