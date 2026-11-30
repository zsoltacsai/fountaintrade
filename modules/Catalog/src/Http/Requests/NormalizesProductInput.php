<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Requests;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;

trait NormalizesProductInput
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'sku' => $this->trimmed('sku'),
            'name' => $this->trimmed('name'),
            'description' => $this->normalizedDescription(),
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

    private function normalizedDescription(): ?string
    {
        $value = $this->input('description');

        if (! is_string($value)) {
            return null;
        }

        $description = trim($value);

        return $description === '' ? null : $description;
    }
}
