<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use Normalizer;

final readonly class ProductInputNormalizer
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{sku: mixed, name: mixed, description: string|null}
     */
    public function normalize(array $input): array
    {
        return [
            'sku' => $this->trimmed($input['sku'] ?? null),
            'name' => $this->trimmed($input['name'] ?? null),
            'description' => $this->description($input['description'] ?? null),
        ];
    }

    public function description(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $description = trim($value);

        return $description === '' ? null : $description;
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
