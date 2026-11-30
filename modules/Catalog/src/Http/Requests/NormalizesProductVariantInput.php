<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Requests;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;

trait NormalizesProductVariantInput
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'sku' => $this->trimmed('sku'),
            'name' => $this->trimmed('name'),
            'size' => $this->nullableTrimmed('size'),
            'color' => $this->nullableTrimmed('color'),
        ]);
    }

    protected function currentTenantId(): int
    {
        return (int) (app(TenantContext::class)->currentTenantId() ?? 0);
    }

    private function trimmed(string $key): mixed
    {
        $value = $this->input($key);

        return is_string($value) ? trim($value) : $value;
    }

    private function nullableTrimmed(string $key): mixed
    {
        $value = $this->input($key);

        if (! is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
